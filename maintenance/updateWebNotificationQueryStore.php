<?php

use MediaWiki\Extension\NotifyMe\ForeignNotification;
use MediaWiki\Extension\NotifyMe\Storage\NotificationStore;
use MediaWiki\Extension\NotifyMe\Storage\WebNotificationQueryStore;
use MediaWiki\Maintenance\Maintenance;

require_once __DIR__ . '/../../../maintenance/Maintenance.php';

class UpdateWebNotificationQueryStore extends Maintenance {
	public function __construct() {
		parent::__construct();
		$this->addDescription( 'Update query store for web notitications' );
	}

	public function execute() {
		$this->output( "Clearing query store\n" );

		/** @var WebNotificationQueryStore $queryStore */
		$queryStore = $this->getServiceContainer()->getService( 'NotifyMe.WebQueryStore' );
		$queryStore->clearAll();

		$this->output( "Querying notifications\n" );
		/** @var NotificationStore $notificationStore */
		$notificationStore = $this->getServiceContainer()->getService( 'NotifyMe.Store' );

		$notifications = $notificationStore
			->forChannel( 'web' )
			->forWikiId( \MediaWiki\WikiMap\WikiMap::getCurrentWikiId() )
			->query();

		if ( empty( $notifications ) ) {
			$this->output( "No notifications found\n" );
			return;
		}
		$this->output( "Updating query store for " . count( $notifications ) . " notifications\n" );
		foreach ( $notifications as $notification ) {
			if ( $notification instanceof ForeignNotification ) {
				// Only process notifications for current wiki
				continue;
			}
			$queryStore->add( $notification );
		}
		$this->output( "Done\n" );
	}
}

$maintClass = UpdateWebNotificationQueryStore::class;
require_once RUN_MAINTENANCE_IF_MAIN;
