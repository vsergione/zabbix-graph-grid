<?php declare(strict_types = 1);

/**
 * Graph Grid widget form view.
 *
 * @var CView $this
 * @var array $data
 */

$form = new CWidgetFormView($data);

$groupids_field = array_key_exists('groupids', $data['fields'])
	? new CWidgetFieldMultiSelectGroupView($data['fields']['groupids'])
	: null;

$hostids_field = array_key_exists('hostids', $data['fields'])
	? (new CWidgetFieldMultiSelectHostView($data['fields']['hostids']))
		->setFilterPreselect($groupids_field !== null
			? [
				'id' => $groupids_field->getId(),
				'accept' => CMultiSelect::FILTER_PRESELECT_ACCEPT_ID,
				'submit_as' => 'groupid'
			]
			: []
		)
	: null;

$form
	->addField($groupids_field)
	->addField($hostids_field)
	->addField(array_key_exists('evaltype_host', $data['fields'])
		? new CWidgetFieldRadioButtonListView($data['fields']['evaltype_host'])
		: null
	)
	->addField(array_key_exists('host_tags', $data['fields'])
		? new CWidgetFieldTagsView($data['fields']['host_tags'])
		: null
	)
	->addField(array_key_exists('host_name_pattern', $data['fields'])
		? new CWidgetFieldTextBoxView($data['fields']['host_name_pattern'])
		: null
	)
	->addField(array_key_exists('override_hostid', $data['fields'])
		? new CWidgetFieldMultiSelectOverrideHostView($data['fields']['override_hostid'])
		: null
	)
	->addField(
		new CWidgetFieldRadioButtonListView($data['fields']['item_match'])
	)
	->addField(
		new CWidgetFieldTextBoxView($data['fields']['item_pattern'])
	)
	->addField(
		new CWidgetFieldRadioButtonListView($data['fields']['evaltype_item'])
	)
	->addField(
		new CWidgetFieldTagsView($data['fields']['item_tags'])
	)
	->addField(
		new CWidgetFieldSelectView($data['fields']['visualization'])
	)
	->addField(
		new CWidgetFieldTimePeriodView($data['fields']['time_period'])
	)
	->addField(
		new CWidgetFieldThresholdsView($data['fields']['thresholds'])
	)
	->addField(
		new CWidgetFieldTextBoxView($data['fields']['units'])
	)
	->addField(
		new CWidgetFieldIntegerBoxView($data['fields']['decimals'])
	)
	->addField(
		new CWidgetFieldTextBoxView($data['fields']['value_min'])
	)
	->addField(
		new CWidgetFieldTextBoxView($data['fields']['value_max'])
	)
	->addField(
		new CWidgetFieldRadioButtonListView($data['fields']['layout_mode'])
	)
	->addField(
		new CWidgetFieldIntegerBoxView($data['fields']['columns'])
	)
	->addField(
		new CWidgetFieldIntegerBoxView($data['fields']['min_cell_width'])
	)
	->addField(
		new CWidgetFieldSelectView($data['fields']['sort_by'])
	)
	->addField(
		new CWidgetFieldIntegerBoxView($data['fields']['max_hosts'])
	)
	->addField(
		new CWidgetFieldCheckBoxView($data['fields']['show_hostname'])
	)
	->addField(
		new CWidgetFieldCheckBoxView($data['fields']['show_problems'])
	)
	->addField(
		new CWidgetFieldCheckBoxView($data['fields']['show_maintenance'])
	)
	->addField(
		new CWidgetFieldSelectView($data['fields']['click_action'])
	)
	->show();
