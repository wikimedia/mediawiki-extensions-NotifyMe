<?php

use MediaWiki\Extension\NotifyMe\Storage\NotificationStore;
use MediaWiki\Extension\NotifyMe\Storage\WebNotificationQueryStore;
use MediaWiki\Maintenance\Maintenance;

require_once __DIR__ . '/../../../maintenance/Maintenance.php';

class DeleteAll extends Maintenance {

	/**
	 * @inheritDoc
	 */
	public function __construct() {
		parent::__construct();
		$this->addDescription( 'Update query store for web notitications' );
	}

	public function execute() {
		$this->output( "Clearing instance notifications\n" );

		/** @var NotificationStore $notificationStore */
		$notificationStore = $this->getServiceContainer()->getService( 'NotifyMe.Store' );
		$notificationStore->clearAll();

		/** @var WebNotificationQueryStore $queryStore */
		$queryStore = $this->getServiceContainer()->getService( 'NotifyMe.WebQueryStore' );
		$queryStore->clearAll();

		$this->output( "Done\n" );
	}
}

$maintClass = DeleteAll::class;
require_once RUN_MAINTENANCE_IF_MAIN;
