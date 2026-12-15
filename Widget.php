<?php declare(strict_types = 1);

namespace Modules\GraphGrid;

use Zabbix\Core\CWidget;

class Widget extends CWidget {

	public const VIZ_LINE = 0;
	public const VIZ_SPARKLINE = 1;
	public const VIZ_GAUGE = 2;
	public const VIZ_VALUE = 3;
	public const VIZ_STATUS = 4;
	public const VIZ_BAR = 5;

	public const SORT_HOST_ASC = 0;
	public const SORT_HOST_DESC = 1;
	public const SORT_VALUE_ASC = 2;
	public const SORT_VALUE_DESC = 3;

	public const ITEM_MATCH_KEY = 0;
	public const ITEM_MATCH_NAME = 1;

	public const LAYOUT_COLUMNS = 0;
	public const LAYOUT_AUTO = 1;

	public function getDefaultName(): string {
		return _('Graph Grid');
	}

	public function getTranslationStrings(): array {
		return [
			'class.widget.js' => [
				'No data' => _('No data'),
				'No hosts matched the filter.' => _('No hosts matched the filter.'),
				'Open graph' => _('Open graph'),
				'Open latest data' => _('Open latest data'),
				'Open host' => _('Open host'),
				'Problems' => _('Problems')
			]
		];
	}
}
