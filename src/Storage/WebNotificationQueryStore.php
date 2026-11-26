<?php

namespace MediaWiki\Extension\NotifyMe\Storage;

use Exception;
use MediaWiki\Config\Config;
use MediaWiki\Extension\NotifyMe\BucketProvider;
use MediaWiki\Extension\NotifyMe\Storage\FilterBucket\CategoryBucket;
use MediaWiki\Extension\NotifyMe\Storage\FilterBucket\INotificationFilterBucket;
use MediaWiki\Extension\NotifyMe\Storage\FilterBucket\NamespaceBucket;
use MediaWiki\Extension\NotifyMe\Storage\FilterBucket\SourceWikiBucket;
use MediaWiki\Extension\NotifyMe\Storage\FilterBucket\TitleBucket;
use MediaWiki\HookContainer\HookContainer;
use MediaWiki\Language\Language;
use MediaWiki\Page\WikiPageFactory;
use MediaWiki\Title\Title;
use MediaWiki\Title\TitleFactory;
use MediaWiki\User\UserIdentity;
use MediaWiki\WikiMap\WikiMap;
use MWStake\MediaWiki\Component\Events\ITitleEvent;
use MWStake\MediaWiki\Component\Events\Notification;
use Wikimedia\Rdbms\FakeResultWrapper;
use Wikimedia\Rdbms\ILoadBalancer;
use Wikimedia\Rdbms\IResultWrapper;

class WebNotificationQueryStore {

	public const SEARCH_IN_WIKIS_ALL = '*';

	/** @var ILoadBalancer */
	private $loadBalancer;

	/** @var WikiPageFactory */
	private $wikiPageFactory;

	/** @var TitleFactory */
	private $titleFactory;

	/** @var BucketProvider */
	private $bucketProvider;

	/** @var Language */
	private $language;

	/** @var HookContainer */
	private $hookContainer;

	/** @var Config */
	private $config;

	/** @var string */
	private $wikiId;

	/** @var ?array */
	private ?array $cacheTotalCount = null;

	/**
	 * @param ILoadBalancer $loadBalancer
	 * @param WikiPageFactory $wikiPageFactory
	 * @param TitleFactory $titleFactory
	 * @param Language $language
	 * @param BucketProvider $bucketProvider
	 * @param HookContainer $hookContainer
	 * @param Config $config
	 */
	public function __construct(
		ILoadBalancer $loadBalancer, WikiPageFactory $wikiPageFactory, TitleFactory $titleFactory,
		Language $language, BucketProvider $bucketProvider, HookContainer $hookContainer, Config $config
	) {
		$this->loadBalancer = $loadBalancer;
		$this->wikiPageFactory = $wikiPageFactory;
		$this->titleFactory = $titleFactory;
		$this->language = $language;
		$this->bucketProvider = $bucketProvider;
		$this->hookContainer = $hookContainer;
		$this->config = $config;
		$this->wikiId = WikiMap::getCurrentWikiId();
	}

	/**
	 * @param Notification $notification
	 *
	 * @return bool
	 * @throws Exception
	 */
	public function add( Notification $notification ): bool {
		$db = $this->loadBalancer->getConnection( DB_PRIMARY );
		$data = [
			'nwqs_notification_id' => $notification->getId(),
			'nwqs_target_user' => $notification->getTargetUser()->getId(),
			'nwqs_notification_timestamp' => $db->timestamp( $notification->getEvent()->getTime() ),
			'nwqs_status' => $notification->getStatus()->getStatus(),
			'nwqs_buckets' => $this->getBuckets( $notification ),
			'nwqs_wiki_id' => $this->wikiId,
		];
		if ( $notification->getEvent() instanceof ITitleEvent ) {
			$title = $notification->getEvent()->getTitle();
			$data['nwqs_namespace_id'] = $title->getNamespace();
			$data['nwqs_namespace_text'] = $title->getNsText();
			$data['nwqs_title'] = $title->getDBkey();
			$data['nwqs_categories'] = $this->getCategories( $title );
		}

		try {
			return $db->insert(
				'notifications_web_query_store',
				$data,
				__METHOD__
			);
		} catch ( Exception $e ) {
			return false;
		}
	}

	/**
	 * Get available filter values for a user
	 * @param UserIdentity $user
	 * @param string $status "pending"/"completed"/"all", depending on which notifications we need information about
	 *
	 * @return array
	 */
	public function getFilterMeta( UserIdentity $user, string $status ) {
		$buckets = [
			new TitleBucket( $this->getTotalCount( $status, $user ) ),
			new CategoryBucket( $this->titleFactory, $this, $user, $status ),
			new NamespaceBucket( $this->language, $this, $user, $status ),
		];
		if ( $this->config->get( 'NotifyMeUseWikiFilter' ) === true ) {
			$buckets = [
				new TitleBucket( $this->getTotalCount( $status, $user ) ),
				new SourceWikiBucket( $this->hookContainer, $this->config, $this, $user, $status )
			];
		}

		$this->hookContainer->run( 'NotifyMeGetFilterMeta', [ &$buckets, $this, $user, $status ] );

		return $this->serializeBuckets( $buckets );
	}

	/**
	 * @param INotificationFilterBucket[] $buckets
	 * @return array
	 */
	private function serializeBuckets( array $buckets ): array {
		$res = [];
		foreach ( $buckets as $bucket ) {
			$res[] = [
				'label' => $bucket->getLabel()->text(),
				'type' => $bucket->getType(),
				'items' => array_map(
					static function ( $option ) {
						return [
							'key' => $option->getDataKey(),
							'count' => $option->getCount(),
							'label' => $option->getLabel()->text(),
							'attr' => $option->getAttr()
						];
					},
					$bucket->getOptions()
				)
			];
		}

		return $res;
	}

	/**
	 * Truncate table
	 *
	 * @return void
	 * @throws Exception
	 */
	public function clearAll() {
		if ( !defined( 'DO_MAINTENANCE' ) ) {
			throw new Exception( 'This method can only be called from maintenance scripts' );
		}
		$db = $this->loadBalancer->getConnection( DB_PRIMARY );
		$db->newDeleteQueryBuilder()
			->deleteFrom( 'notifications_web_query_store' )
			->where( [ 'nwqs_wiki_id' => $this->wikiId ] )
			->caller( __METHOD__ )
			->execute();
	}

	/**
	 * @param array|null $conds
	 * @param array|null $options
	 *
	 * @return \Wikimedia\Rdbms\IResultWrapper
	 */
	public function query( ?array $conds = [], ?array $options = [] ) {
		$eventTypes = $this->bucketProvider->getEventTypes();
		if ( empty( $eventTypes ) ) {
			return new FakeResultWrapper( [] );
		}
		$db = $this->loadBalancer->getConnection( DB_REPLICA );
		$conds[] = 'ni_event_type IN (' . $db->makeList( $eventTypes ) . ')';
		$this->addWikiIdCondition( $conds );

		return $db->newSelectQueryBuilder()
			->table( 'notifications_web_query_store', 'nwqs' )
			->table( 'notifications_instance', 'ni' )
			->select( [
				'ni_event_type',
				'nwqs_notification_id',
				'nwqs_target_user',
				'nwqs_notification_timestamp',
				'nwqs_status',
				'nwqs_namespace_id',
				'nwqs_namespace_text',
				'nwqs_title',
				'nwqs_categories',
				'nwqs_buckets',
				'nwqs_wiki_id'
			] )
			->where( $conds )
			->options( $options )
			->caller( __METHOD__ )
			->join( 'notifications_instance', 'ni', [
				'ni_id = nwqs_notification_id'
			] )
			->fetchResultSet();
	}

	/**
	 * @param UserIdentity $forUser
	 * @param string $forStatus
	 * @param array $fields
	 * @param array $conds
	 * @param array $options
	 * @return IResultWrapper
	 */
	public function rawQuery(
		UserIdentity $forUser, string $forStatus, array $fields, array $conds = [], array $options = []
	): IResultWrapper {
		$eventTypes = $this->bucketProvider->getEventTypes();
		if ( empty( $eventTypes ) ) {
			return new FakeResultWrapper( [] );
		}
		$db = $this->loadBalancer->getConnection( DB_REPLICA );
		$conds[] = 'ni_event_type IN (' . $db->makeList( $eventTypes ) . ')';
		$conds['nwqs_target_user'] = $forUser->getId();

		if ( $forStatus !== 'all' ) {
			$conds['nwqs_status'] = $forStatus;
		}

		$this->addWikiIdCondition( $conds );

		return $db->newSelectQueryBuilder()
			->table( 'notifications_web_query_store', 'nwqs' )
			->table( 'notifications_instance', 'ni' )
			->select( $fields )
			->where( $conds )
			->options( $options )
			->caller( __METHOD__ )
			->join( 'notifications_instance', 'ni', [
				'ni_id = nwqs_notification_id'
			] )
			->fetchResultSet();
	}

	/**
	 * Same as {@link WebNotificationQueryStore::count()}, but just counts read/unread/all notifications.
	 *
	 * @param string $status "pending"/"completed"/"all", depending on which notifications we need information about
	 * @param UserIdentity $user
	 * @return int
	 */
	public function getTotalCount( string $status, UserIdentity $user ): int {
		$userId = $user->getId();
		if ( !isset( $this->cacheTotalCount[$userId][$status] ) ) {
			$res = $this->rawQuery( $user, $status, [ 'COUNT( nwqs_notification_id ) as count' ] );
			if ( !$res->numRows() ) {
				$this->cacheTotalCount[$userId][$status] = 0;
				return 0;
			}
			$row = $res->fetchObject();
			$this->cacheTotalCount[$userId][$status] = (int)$row->count;
		}
		return $this->cacheTotalCount[$userId][$status];
	}

	/**
	 * @param Notification $notification
	 *
	 * @return bool
	 */
	public function update( Notification $notification ): bool {
		$db = $this->loadBalancer->getConnection( DB_PRIMARY );
		try {
			return $db->update(
				'notifications_web_query_store',
				[
					'nwqs_status' => $notification->getStatus()->getStatus(),
				],
				[
					'nwqs_notification_id' => $notification->getId()
				],
				__METHOD__
			);
		} catch ( Exception $e ) {
			return false;
		}
	}

	/**
	 * @return void
	 */
	public function cleanUpNonExisting() {
		// Remove all rows linking to notifications that no longer exist
		$db = $this->loadBalancer->getConnection( DB_PRIMARY );
		$existing = $db->newSelectQueryBuilder()
			->select( [ 'ni_id' ] )
			->from( 'notifications_instance' )
			->where( [ 'ni_wiki_id' => $this->wikiId ] )
			->caller( __METHOD__ )
			->fetchResultSet();

		$existingIds = [];
		foreach ( $existing as $row ) {
			$existingIds[] = $row->ni_id;
		}
		if ( empty( $existingIds ) ) {
			// Clear all
			$db->newDeleteQueryBuilder()
				->deleteFrom( 'notifications_web_query_store' )
				->where( [ 'nwqs_wiki_id' => $this->wikiId ] )
				->caller( __METHOD__ )
				->execute();
			return;
		}

		$db->newDeleteQueryBuilder()
			->deleteFrom( 'notifications_web_query_store' )
			->where( [
				'nwqs_notification_id NOT IN (' . $db->makeList( $existingIds ) . ')',
				'nwqs_wiki_id' => $this->wikiId,
			] )
			->caller( __METHOD__ )
			->execute();
	}

	/**
	 * @param array &$conds
	 * @return void
	 */
	private function addWikiIdCondition( array &$conds ): void {
		if ( !isset( $conds['nwqs_wiki_id'] ) ) {
			$wikis = [ static::SEARCH_IN_WIKIS_ALL ];
			$this->hookContainer->run( 'NotifyMeSearchInWikis', [ &$wikis ] );
			if ( is_array( $wikis ) && !in_array( static::SEARCH_IN_WIKIS_ALL, $wikis ) && !empty( $wikis ) ) {
				$conds['nwqs_wiki_id'] = $wikis;
			}
		}
	}

	/**
	 * @param Title $title
	 *
	 * @return string
	 */
	private function getCategories( Title $title ): string {
		if ( !$title->exists() ) {
			return '';
		}
		$wikiPage = $this->wikiPageFactory->newFromTitle( $title );
		$po = $wikiPage->getParserOutput();
		if ( !$po ) {
			return '';
		}
		$categories = $po->getCategoryNames();

		return implode( '|', $categories );
	}

	/**
	 * @param Notification $notification
	 *
	 * @return string
	 * @throws Exception
	 */
	private function getBuckets( Notification $notification ): string {
		$buckets = $this->bucketProvider->getEventBuckets( $notification->getEvent() );
		return implode( '|', $buckets );
	}
}
