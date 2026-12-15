<?php declare(strict_types = 1);

namespace Modules\GraphGrid\Includes;

use CWidgetsData;
use Modules\GraphGrid\Widget;
use Zabbix\Widgets\{
	CWidgetField,
	CWidgetForm
};
use Zabbix\Widgets\Fields\{
	CWidgetFieldCheckBox,
	CWidgetFieldIntegerBox,
	CWidgetFieldMultiSelectGroup,
	CWidgetFieldMultiSelectHost,
	CWidgetFieldMultiSelectOverrideHost,
	CWidgetFieldRadioButtonList,
	CWidgetFieldSelect,
	CWidgetFieldTags,
	CWidgetFieldTextBox,
	CWidgetFieldThresholds,
	CWidgetFieldTimePeriod
};

/**
 * Graph Grid widget configuration form.
 */
class WidgetForm extends CWidgetForm {

	public const DEFAULT_MAX_HOSTS = 48;
	public const MAX_HOSTS_LIMIT = 200;
	public const DEFAULT_COLUMNS = 4;
	public const DEFAULT_MIN_CELL_WIDTH = 180;
	public const DEFAULT_DECIMALS = 2;

	public function addFields(): self {
		return $this
			->addField($this->isTemplateDashboard()
				? null
				: new CWidgetFieldMultiSelectGroup('groupids', _('Host groups'))
			)
			->addField($this->isTemplateDashboard()
				? null
				: new CWidgetFieldMultiSelectHost('hostids', _('Hosts'))
			)
			->addField($this->isTemplateDashboard()
				? null
				: (new CWidgetFieldRadioButtonList('evaltype_host', _('Host tags'), [
					TAG_EVAL_TYPE_AND_OR => _('And/Or'),
					TAG_EVAL_TYPE_OR => _('Or')
				]))->setDefault(TAG_EVAL_TYPE_AND_OR)
			)
			->addField($this->isTemplateDashboard()
				? null
				: new CWidgetFieldTags('host_tags')
			)
			->addField($this->isTemplateDashboard()
				? null
				: new CWidgetFieldTextBox('host_name_pattern', _('Host name pattern'))
			)
			->addField(
				new CWidgetFieldMultiSelectOverrideHost()
			)
			->addField(
				(new CWidgetFieldRadioButtonList('item_match', _('Item match'), [
					Widget::ITEM_MATCH_KEY => _('Item key'),
					Widget::ITEM_MATCH_NAME => _('Item name')
				]))->setDefault(Widget::ITEM_MATCH_KEY)
			)
			->addField(
				(new CWidgetFieldTextBox('item_pattern', _('Item pattern')))
					->setFlags(CWidgetField::FLAG_NOT_EMPTY | CWidgetField::FLAG_LABEL_ASTERISK)
					->setDefault('system.cpu.load[all,avg1]')
			)
			->addField(
				(new CWidgetFieldRadioButtonList('evaltype_item', _('Item tags'), [
					TAG_EVAL_TYPE_AND_OR => _('And/Or'),
					TAG_EVAL_TYPE_OR => _('Or')
				]))->setDefault(TAG_EVAL_TYPE_AND_OR)
			)
			->addField(
				new CWidgetFieldTags('item_tags')
			)
			->addField(
				(new CWidgetFieldSelect('visualization', _('Visualization'), [
					Widget::VIZ_LINE => _('Line graph'),
					Widget::VIZ_SPARKLINE => _('Sparkline + value'),
					Widget::VIZ_GAUGE => _('Gauge'),
					Widget::VIZ_VALUE => _('Single value'),
					Widget::VIZ_STATUS => _('Status tile'),
					Widget::VIZ_BAR => _('Horizontal bar')
				]))->setDefault(Widget::VIZ_LINE)
			)
			->addField(
				(new CWidgetFieldTimePeriod('time_period', _('Time period')))
					->setDefault([
						CWidgetField::FOREIGN_REFERENCE_KEY => CWidgetField::createTypedReference(
							CWidgetField::REFERENCE_DASHBOARD, CWidgetsData::DATA_TYPE_TIME_PERIOD
						)
					])
					->setFlags(CWidgetField::FLAG_NOT_EMPTY | CWidgetField::FLAG_LABEL_ASTERISK)
			)
			->addField(
				new CWidgetFieldThresholds('thresholds', _('Thresholds'))
			)
			->addField(
				(new CWidgetFieldTextBox('units', _('Units')))
			)
			->addField(
				(new CWidgetFieldIntegerBox('decimals', _('Decimal places'), 0, 6))
					->setDefault(self::DEFAULT_DECIMALS)
			)
			->addField(
				(new CWidgetFieldTextBox('value_min', _('Min')))
					->setDefault('0')
			)
			->addField(
				(new CWidgetFieldTextBox('value_max', _('Max')))
					->setDefault('100')
			)
			->addField(
				(new CWidgetFieldRadioButtonList('layout_mode', _('Layout'), [
					Widget::LAYOUT_COLUMNS => _('Fixed columns'),
					Widget::LAYOUT_AUTO => _('Auto-fit')
				]))->setDefault(Widget::LAYOUT_COLUMNS)
			)
			->addField(
				(new CWidgetFieldIntegerBox('columns', _('Columns'), 1, 12))
					->setDefault(self::DEFAULT_COLUMNS)
			)
			->addField(
				(new CWidgetFieldIntegerBox('min_cell_width', _('Min cell width'), 80, 800))
					->setDefault(self::DEFAULT_MIN_CELL_WIDTH)
			)
			->addField(
				(new CWidgetFieldSelect('sort_by', _('Sort by'), [
					Widget::SORT_HOST_ASC => _('Host name (A–Z)'),
					Widget::SORT_HOST_DESC => _('Host name (Z–A)'),
					Widget::SORT_VALUE_ASC => _('Value (ascending)'),
					Widget::SORT_VALUE_DESC => _('Value (descending)')
				]))->setDefault(Widget::SORT_HOST_ASC)
			)
			->addField(
				(new CWidgetFieldIntegerBox('max_hosts', _('Max hosts'), 1, self::MAX_HOSTS_LIMIT))
					->setDefault(self::DEFAULT_MAX_HOSTS)
			)
			->addField(
				(new CWidgetFieldCheckBox('show_hostname', _('Show host name')))->setDefault(1)
			)
			->addField(
				(new CWidgetFieldCheckBox('show_problems', _('Show problem severity badge')))->setDefault(0)
			)
			->addField(
				(new CWidgetFieldCheckBox('show_maintenance', _('Show hosts in maintenance')))->setDefault(0)
			)
			->addField(
				(new CWidgetFieldSelect('click_action', _('On cell click'), [
					0 => _('Item graph'),
					1 => _('Latest data'),
					2 => _('Host menu')
				]))->setDefault(0)
			);
	}

	public function validate(bool $strict = false): array {
		$errors = parent::validate($strict);

		if ($errors) {
			return $errors;
		}

		$pattern = trim((string) $this->getFieldValue('item_pattern'));

		if ($pattern === '') {
			$errors[] = _s('Invalid parameter "%1$s": %2$s.', _('Item pattern'), _('cannot be empty'));
		}

		return $errors;
	}
}
