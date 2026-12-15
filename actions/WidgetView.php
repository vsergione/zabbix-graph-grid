<?php declare(strict_types = 1);

namespace Modules\GraphGrid\Actions;

use API;
use CArrayHelper;
use CControllerDashboardWidgetView;
use CControllerResponseData;
use CItemHelper;
use CNumberParser;
use CParser;
use CSettingsHelper;
use CUrl;
use Manager;
use Modules\GraphGrid\Widget;

/**
 * Graph Grid widget data action.
 *
 * Item matching: when multiple items match the pattern on one host, the first item
 * after sorting by resolved name (ascending) is used. No aggregation across matches.
 */
class WidgetView extends CControllerDashboardWidgetView {

	private const SERIES_POINTS = 60;

	protected function doAction(): void {
		$data = [
			'name' => $this->getInput('name', $this->widget->getDefaultName()),
			'user' => [
				'debug_mode' => $this->getDebugMode()
			],
			'vars' => [
				'cells' => [],
				'config' => $this->getClientConfig(),
				'time_period' => $this->getTimePeriodPayload()
			]
		];

		if ($this->isTemplateDashboard() && !$this->fields_values['override_hostid']) {
			$data['error'] = _('No data.');
			$this->setResponse(new CControllerResponseData($data));

			return;
		}

		$cells = $this->buildCells();
		$data['vars']['cells'] = $cells;
		$data['vars']['truncated'] = count($cells) >= (int) $this->fields_values['max_hosts'];

		$this->setResponse(new CControllerResponseData($data));
	}

	private function getClientConfig(): array {
		return [
			'visualization' => (int) $this->fields_values['visualization'],
			'layout_mode' => (int) $this->fields_values['layout_mode'],
			'columns' => (int) $this->fields_values['columns'],
			'min_cell_width' => (int) $this->fields_values['min_cell_width'],
			'show_hostname' => (int) $this->fields_values['show_hostname'] === 1,
			'show_problems' => (int) $this->fields_values['show_problems'] === 1,
			'click_action' => (int) $this->fields_values['click_action'],
			'decimals' => (int) $this->fields_values['decimals'],
			'units' => (string) $this->fields_values['units'],
			'value_min' => $this->parseNumber((string) $this->fields_values['value_min'], 0.0),
			'value_max' => $this->parseNumber((string) $this->fields_values['value_max'], 100.0),
			'thresholds' => $this->normalizeThresholds($this->fields_values['thresholds'] ?? [])
		];
	}

	private function getTimePeriodPayload(): array {
		$period = $this->fields_values['time_period'] ?? null;

		if (!is_array($period) || !array_key_exists('from_ts', $period) || !array_key_exists('to_ts', $period)) {
			$to = time();
			$from = $to - SEC_PER_HOUR;

			return [
				'from' => 'now-1h',
				'to' => 'now',
				'from_ts' => $from,
				'to_ts' => $to
			];
		}

		return [
			'from' => $period['from'] ?? '',
			'to' => $period['to'] ?? '',
			'from_ts' => (int) $period['from_ts'],
			'to_ts' => (int) $period['to_ts']
		];
	}

	private function buildCells(): array {
		$hosts = $this->getHosts();

		if (!$hosts) {
			return [];
		}

		$hostids = array_keys($hosts);
		$items_by_host = $this->getItemsByHost($hostids);

		if (!$items_by_host) {
			return [];
		}

		$items = [];

		foreach ($items_by_host as $item) {
			$items[$item['itemid']] = $item;
		}

		$history_period = timeUnitToSeconds(CSettingsHelper::get(CSettingsHelper::HISTORY_PERIOD));
		$last_values = Manager::History()->getLastValues(array_values($items), 1, $history_period);

		$need_series = in_array((int) $this->fields_values['visualization'], [
			Widget::VIZ_LINE,
			Widget::VIZ_SPARKLINE
		], true);

		$series_by_item = $need_series
			? $this->getSeriesData(array_values($items))
			: [];

		$problems_by_host = ((int) $this->fields_values['show_problems'] === 1)
			? $this->getHighestProblemSeverity(array_keys($items_by_host))
			: [];

		$cells = [];

		foreach ($items_by_host as $hostid => $item) {
			$itemid = $item['itemid'];
			$has_value = array_key_exists($itemid, $last_values) && $last_values[$itemid];
			$value = $has_value ? $last_values[$itemid][0]['value'] : null;
			$clock = $has_value ? (int) $last_values[$itemid][0]['clock'] : null;
			$is_numeric = in_array((int) $item['value_type'], [ITEM_VALUE_TYPE_FLOAT, ITEM_VALUE_TYPE_UINT64], true);

			$units = (string) $this->fields_values['units'];

			if ($units === '') {
				$units = $item['units'];
			}

			$cells[] = [
				'hostid' => $hostid,
				'hostname' => $hosts[$hostid]['name'],
				'itemid' => $itemid,
				'item_name' => $item['name'],
				'item_key' => $item['key_'],
				'value' => $is_numeric && $value !== null ? (float) $value : $value,
				'value_raw' => $value,
				'clock' => $clock,
				'units' => $units,
				'value_type' => (int) $item['value_type'],
				'is_numeric' => $is_numeric,
				'series' => $series_by_item[$itemid] ?? [],
				'problem_severity' => $problems_by_host[$hostid] ?? null,
				'urls' => [
					'graph' => (new CUrl('history.php'))
						->setArgument('action', 'showgraph')
						->setArgument('itemids[]', $itemid)
						->getUrl(),
					'latest' => (new CUrl('history.php'))
						->setArgument('action', 'showvalues')
						->setArgument('itemids[]', $itemid)
						->getUrl(),
					'host' => (new CUrl('zabbix.php'))
						->setArgument('action', 'host.view')
						->setArgument('filter_hostids[]', $hostid)
						->setArgument('filter_set', '1')
						->getUrl()
				]
			];
		}

		return $this->sortAndLimit($cells);
	}

	private function getHosts(): array {
		$groupids = null;
		$hostids = null;
		$evaltype = null;
		$tags = null;

		if ($this->fields_values['override_hostid']) {
			$hostids = $this->fields_values['override_hostid'];
		}
		else {
			if (!$this->isTemplateDashboard() && !empty($this->fields_values['groupids'])) {
				$groupids = getSubGroups($this->fields_values['groupids']);
			}

			if (!$this->isTemplateDashboard() && !empty($this->fields_values['hostids'])) {
				$hostids = $this->fields_values['hostids'];
			}

			if (!$this->isTemplateDashboard() && !empty($this->fields_values['host_tags'])) {
				$evaltype = $this->fields_values['evaltype_host'];
				$tags = $this->fields_values['host_tags'];
			}
		}

		$filter = ((int) $this->fields_values['show_maintenance'] !== 1)
			? ['maintenance_status' => HOST_MAINTENANCE_STATUS_OFF]
			: null;

		$host_name_pattern = !$this->isTemplateDashboard()
			? trim((string) ($this->fields_values['host_name_pattern'] ?? ''))
			: '';

		// Without groups/hosts/tags/override/name pattern, avoid loading the entire inventory.
		if ($groupids === null && $hostids === null && $tags === null && $host_name_pattern === '') {
			return [];
		}

		$options = [
			'output' => ['hostid', 'name'],
			'groupids' => $groupids,
			'hostids' => $hostids,
			'evaltype' => $evaltype,
			'tags' => $tags,
			'filter' => $filter,
			'monitored_hosts' => true,
			'preservekeys' => true
		];

		if ($host_name_pattern !== '') {
			$options['search'] = ['name' => $host_name_pattern];
			$options['searchWildcardsEnabled'] = true;
			$options['searchByAny'] = true;
		}

		return API::Host()->get($options);
	}

	/**
	 * Returns at most one matching item per hostid.
	 */
	private function getItemsByHost(array $hostids): array {
		$pattern = trim((string) $this->fields_values['item_pattern']);
		$match = (int) $this->fields_values['item_match'];
		$search_field = $match === Widget::ITEM_MATCH_KEY ? 'key_' : 'name_resolved';

		$options = [
			'output' => ['itemid', 'hostid', 'name_resolved', 'key_', 'units', 'value_type', 'history', 'trends'],
			'hostids' => $hostids,
			'webitems' => true,
			'filter' => [
				'status' => ITEM_STATUS_ACTIVE,
				'value_type' => [ITEM_VALUE_TYPE_FLOAT, ITEM_VALUE_TYPE_UINT64]
			],
			'searchWildcardsEnabled' => true,
			'searchByAny' => true,
			'preservekeys' => true
		];

		if ($pattern !== '*' && $pattern !== '') {
			$options['search'] = [$search_field => $pattern];
		}

		if (!empty($this->fields_values['item_tags'])) {
			$options['evaltype'] = $this->fields_values['evaltype_item'];
			$options['tags'] = $this->fields_values['item_tags'];
		}

		$db_items = API::Item()->get($options);

		if (!$db_items) {
			return [];
		}

		$items = CArrayHelper::renameObjectsKeys($db_items, ['name_resolved' => 'name']);
		CArrayHelper::sort($items, ['name', 'key_', 'itemid']);

		$by_host = [];

		foreach ($items as $item) {
			$hostid = $item['hostid'];

			if (array_key_exists($hostid, $by_host)) {
				continue;
			}

			$by_host[$hostid] = $item;
		}

		return $by_host;
	}

	private function getSeriesData(array $items): array {
		if (!$items) {
			return [];
		}

		$period = $this->getTimePeriodPayload();
		$time_from = (int) $period['from_ts'];
		$time_to = (int) $period['to_ts'];

		if ($time_to <= $time_from) {
			$time_to = $time_from + 1;
		}

		$items = CItemHelper::addDataSource($items, $time_from);
		$grouped = ['history' => [], 'trends' => []];

		foreach ($items as $item) {
			$source = ($item['source'] ?? 'history') === 'trends' ? 'trends' : 'history';
			$grouped[$source][] = $item;
		}

		$points = [];

		foreach ($grouped as $group_items) {
			if (!$group_items) {
				continue;
			}

			$results = Manager::History()->getGraphAggregationByWidth(
				$group_items,
				$time_from,
				$time_to,
				self::SERIES_POINTS
			);

			foreach ($results as $itemid => $rows) {
				$data_rows = (is_array($rows) && array_key_exists('data', $rows)) ? $rows['data'] : $rows;
				$series = [];

				if (!is_array($data_rows)) {
					continue;
				}

				foreach ($data_rows as $row) {
					if (!is_array($row) || !array_key_exists('clock', $row)) {
						continue;
					}

					$value = null;

					foreach (['avg', 'value', 'max', 'min'] as $key) {
						if (array_key_exists($key, $row) && $row[$key] !== null && $row[$key] !== '') {
							$value = (float) $row[$key];
							break;
						}
					}

					if ($value === null) {
						continue;
					}

					$series[] = [
						'clock' => (int) $row['clock'],
						'value' => $value
					];
				}

				usort($series, static function (array $a, array $b): int {
					return $a['clock'] <=> $b['clock'];
				});

				$points[$itemid] = $series;
			}
		}

		return $points;
	}

	private function getHighestProblemSeverity(array $hostids): array {
		if (!$hostids) {
			return [];
		}

		$triggers = API::Trigger()->get([
			'output' => ['triggerid', 'priority'],
			'hostids' => $hostids,
			'only_true' => true,
			'monitored' => true,
			'skipDependent' => true,
			'preservekeys' => true
		]);

		if (!$triggers) {
			return [];
		}

		$trigger_hosts = API::Trigger()->get([
			'output' => [],
			'selectHosts' => ['hostid'],
			'triggerids' => array_keys($triggers),
			'preservekeys' => true
		]);

		$by_host = [];

		foreach ($trigger_hosts as $triggerid => $trigger) {
			if (!array_key_exists($triggerid, $triggers)) {
				continue;
			}

			$severity = (int) $triggers[$triggerid]['priority'];

			foreach ($trigger['hosts'] as $host) {
				$hostid = $host['hostid'];

				if (!array_key_exists($hostid, $by_host) || $severity > $by_host[$hostid]) {
					$by_host[$hostid] = $severity;
				}
			}
		}

		$host_map = array_fill_keys($hostids, true);
		$filtered = [];

		foreach ($by_host as $hostid => $severity) {
			if (array_key_exists($hostid, $host_map)) {
				$filtered[$hostid] = $severity;
			}
		}

		return $filtered;
	}

	private function sortAndLimit(array $cells): array {
		$sort = (int) $this->fields_values['sort_by'];

		usort($cells, static function (array $a, array $b) use ($sort): int {
			switch ($sort) {
				case Widget::SORT_HOST_DESC:
					return strnatcasecmp($b['hostname'], $a['hostname']);

				case Widget::SORT_VALUE_ASC:
					return self::compareValues($a['value'], $b['value']);

				case Widget::SORT_VALUE_DESC:
					return self::compareValues($b['value'], $a['value']);

				case Widget::SORT_HOST_ASC:
				default:
					return strnatcasecmp($a['hostname'], $b['hostname']);
			}
		});

		$max = (int) $this->fields_values['max_hosts'];

		if ($max > 0 && count($cells) > $max) {
			$cells = array_slice($cells, 0, $max);
		}

		return array_values($cells);
	}

	private static function compareValues($a, $b): int {
		$a_null = $a === null || $a === '';
		$b_null = $b === null || $b === '';

		if ($a_null && $b_null) {
			return 0;
		}

		if ($a_null) {
			return 1;
		}

		if ($b_null) {
			return -1;
		}

		return $a <=> $b;
	}

	private function normalizeThresholds(array $thresholds): array {
		$normalized = [];
		$parser = new CNumberParser(['with_size_suffix' => true, 'with_time_suffix' => true]);

		foreach ($thresholds as $threshold) {
			if (!is_array($threshold) || !array_key_exists('threshold', $threshold)) {
				continue;
			}

			if ($parser->parse($threshold['threshold']) != CParser::PARSE_SUCCESS) {
				continue;
			}

			$normalized[] = [
				'threshold' => $parser->calcValue(),
				'color' => $threshold['color'] ?? 'E6891A'
			];
		}

		usort($normalized, static function (array $a, array $b): int {
			return $a['threshold'] <=> $b['threshold'];
		});

		return $normalized;
	}

	private function parseNumber(string $value, float $default): float {
		$parser = new CNumberParser(['with_size_suffix' => true, 'with_time_suffix' => true]);

		if ($value === '' || $parser->parse($value) != CParser::PARSE_SUCCESS) {
			return $default;
		}

		return $parser->calcValue();
	}
}
