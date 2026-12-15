<?php declare(strict_types = 1);

/**
 * Graph Grid widget view.
 *
 * @var CView $this
 * @var array $data
 */

$view = new CWidgetView($data);

if (array_key_exists('error', $data) && $data['error'] !== null) {
	$view->setVar('error', $data['error']);
}

foreach ($data['vars'] as $name => $value) {
	$view->setVar($name, $value);
}

$view
	->addItem(
		(new CDiv())
			->addClass('graph-grid')
			->addItem((new CDiv(_('Loading...')))->addClass('graph-grid-placeholder'))
	)
	->show();
