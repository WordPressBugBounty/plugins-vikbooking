<?php
/**
 * @package     VikBooking
 * @subpackage  com_vikbooking
 * @author      Alessio Gaggii - e4j - Extensionsforjoomla.com
 * @copyright   Copyright (C) 2018 e4j - Extensionsforjoomla.com. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE
 * @link        https://vikwp.com
 */

defined('ABSPATH') or die('No script kiddies please!');

// import Joomla view library
jimport('joomla.application.component.view');

class VikBookingViewEdittmplfile extends JViewVikBooking
{
	public function display($tpl = null)
	{
		// This view is usually called within a modal box, so it does not require the toolbar or page title
		
		$fpath = VikRequest::getString('path', '', 'request', VIKREQUEST_ALLOWRAW);
		$pdebug = VikRequest::getInt('e4j_debug', '', 'request');

		// support URL-encoded paths
		$fpath = realpath(is_file($fpath) ? $fpath : urldecode($fpath));
		$fpath = $fpath && is_file($fpath) ? $fpath : '';

		// list of allowed (base) paths matching the requested path
		$allowedPaths = [
			VBO_ADMIN_PATH,
			VBO_SITE_PATH,
			VCM_ADMIN_PATH,
			VCM_SITE_PATH,
		];
		$matchingPath = array_filter($allowedPaths, function($basePath) use ($fpath) {
			return strpos($fpath, $basePath) === 0;
		});
		if (!$matchingPath) {
			// disallow editing third-party plugin files
			VBOHttpDocument::getInstance()->close(200, 'Editing third-party plugin files is forbidden.');
		}

		if ($fpath && !is_file($fpath) && $pdebug > 0) {
			// create an empty file, if requested
			touch($fpath);
		} elseif ($fpath && strpos(basename($fpath), 'config') !== false) {
			// file names should not contain reserved wordings
			$fpath = '';
		}

		// final integrity check
		$fpath = $fpath && is_file($fpath) ? $fpath : '';
		
		$this->fpath = $fpath;
		
		// Display the template
		parent::display($tpl);
	}
}
