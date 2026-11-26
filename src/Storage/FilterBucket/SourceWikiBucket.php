<?php

namespace MediaWiki\Extension\NotifyMe\Storage\FilterBucket;

use MediaWiki\Config\Config;
use MediaWiki\Extension\NotifyMe\Storage\WebNotificationQueryStore;
use MediaWiki\HookContainer\HookContainer;
use MediaWiki\Language\RawMessage;
use MediaWiki\Message\Message;
use MediaWiki\User\UserIdentity;
use MediaWiki\WikiMap\WikiMap;

class SourceWikiBucket extends FilterBucket {

	/** @var string */
	protected string $wikiId;

	/**
	 * @param HookContainer $hookContainer
	 * @param Config $config
	 * @param WebNotificationQueryStore $store
	 * @param UserIdentity $forUser
	 * @param string $forStatus
	 */
	public function __construct(
		private readonly HookContainer $hookContainer,
		private readonly Config $config,
		WebNotificationQueryStore $store,
		UserIdentity $forUser,
		string $forStatus = 'all'
	) {
		parent::__construct( $store, $forUser, $forStatus );
		$this->wikiId = WikiMap::getCurrentWikiId();
	}

	/**
	 * @inheritDoc
	 */
	public function getLabel(): Message {
		return Message::newFromKey( 'notifyme-notification-center-filter-label-source' );
	}

	/**
	 * @return string
	 */
	public function getType(): string {
		return 'source';
	}

	/**
	 * @return FilterBucketOption[]
	 */
	public function getOptions(): array {
		$res = [];
		$values = $this->query();
		if ( count( $values ) === 1 && isset( $values[$this->wikiId] ) ) {
			// Don't show the filter if there are no notifications from other wikis
			return [];
		}
		foreach ( $values as $key => $count ) {
			$res[] = $this->makeOption( $key, $count );
		}

		return $this->sortOptions( array_filter( $res ) );
	}

	/**
	 * Main wiki first, every other instance by its display name.
	 *
	 * @param FilterBucketOption[] $options
	 * @return FilterBucketOption[]
	 */
	private function sortOptions( array $options ): array {
		usort( $options, static function ( FilterBucketOption $a, FilterBucketOption $b ) {
			$aIsRoot = (bool)( $a->getAttr()['is_root'] ?? false );
			$bIsRoot = (bool)( $b->getAttr()['is_root'] ?? false );
			if ( $aIsRoot !== $bIsRoot ) {
				return $aIsRoot ? -1 : 1;
			}

			return strnatcasecmp( $a->getLabel()->text(), $b->getLabel()->text() );
		} );

		return array_values( $options );
	}

	/**
	 * @param string $key
	 * @param int $count
	 * @return FilterBucketOption|null
	 */
	protected function makeOption( string $key, int $count ): ?FilterBucketOption {
		if ( !$count ) {
			return null;
		}

		$wikiData = [
			'wiki_id' => $key,
			'display_text' => $key,
		];
		$this->hookContainer->run( 'GetWikiInfoFromWikiId', [ $key, &$wikiData ] );
		return new FilterBucketOption(
			new RawMessage( $wikiData['display_text'] ),
			$key,
			$count,
			$wikiData
		);
	}

	/**
	 * @return array
	 */
	protected function query(): array {
		$res = $this->store->rawQuery( $this->forUser, $this->forStatus, [ 'nwqs_wiki_id' ] );

		$defaultWikiId = $this->config->get( 'NotifyMeDefaultWikiId' ) ?? null;
		if ( !$defaultWikiId ) {
			$defaultWikiId = $this->wikiId;
		}
		$counts = [ $this->wikiId => 0 ];
		foreach ( $res as $row ) {
			if ( !$row->nwqs_wiki_id ) {
				$counts[$defaultWikiId]++;
				continue;
			}
			if ( !isset( $counts[$row->nwqs_wiki_id] ) ) {
				$counts[$row->nwqs_wiki_id] = 0;
			}
			$counts[$row->nwqs_wiki_id]++;
		}

		return $counts;
	}
}
