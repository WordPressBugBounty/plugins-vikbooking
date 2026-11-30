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

jimport('joomla.application.component.view');

class VikbookingViewSearchsuggestions extends JViewVikBooking
{
	public function display($tpl = null)
	{
		$dbo = JFactory::getDbo();
		$vbo_tn = VikBooking::getTranslator();

		// invoke availability helper class and define settings
		$av_helper = VikBooking::getAvailabilityInstance()
			->setBackForthDays(14)
			->setIsFrontBooking(true);

		// front-end bookings require rates to be defined for the length of stay
		$av_helper->requireRates(true);

		$code = VikRequest::getInt('code', 0, 'request');
		$fromts = VikRequest::getInt('fromts', 0, 'request');
		$tots = VikRequest::getInt('tots', 0, 'request');
		$request_party = (array) VikRequest::getVar('party', array());
		$pcategories = VikRequest::getString('categories', '', 'request');

		// set stay values
		$av_helper->setStayDates(date('Y-m-d', $fromts), date('Y-m-d', $tots));

		// count nights of stay
		$daysdiff = $av_helper->countNightsOfStay();

		// get how many guests were asked in the party
		$party = [];
		$party_guests = [
			'adults'   => 0,
			'children' => 0,
		];
		foreach ($request_party as $nump => $guests) {
			// always cast the request values, as the template uses them to compose links
			$party[$nump] = [
				'adults'   => (int) ($guests['adults'] ?? 0),
				'children' => (int) ($guests['children'] ?? 0),
			];

			// set party involved for this room
			$av_helper->setRoomParty($party[$nump]['adults'], $party[$nump]['children']);

			$party_guests['adults']   += $party[$nump]['adults'];
			$party_guests['children'] += $party[$nump]['children'];
		}

		// get nights requested
		$info_from = getdate($fromts);
		$nights_requested = [];
		for ($n = 0; $n < $daysdiff; $n++) {
			$nights_requested[] = mktime(0, 0, 0, $info_from['mon'], ($info_from['mday'] + $n), $info_from['year']);
		}

		// get rooms IDs available
		$rooms_info = [];
		$q = "SELECT * FROM `#__vikbooking_rooms` WHERE `avail`=1 ORDER BY `name` ASC;";
		$dbo->setQuery($q);
		$getrooms = $dbo->loadAssocList();
		if ($getrooms) {
			$vbo_tn->translateContents($getrooms, '#__vikbooking_rooms');
			foreach ($getrooms as $r) {
				/**
				 * If requested, we apply the same category filter used for the search.
				 * 
				 * @since 	1.14 (J) - 1.4.0 (WP)
				 */
				if (!empty($pcategories) && $pcategories != 'all' && !empty($r['idcat'])) {
					$room_cats = explode(';', $r['idcat']);
					if (!empty($room_cats[0]) && !in_array($pcategories, $room_cats)) {
						// room has got categories, but the filtered one is not available, so skip this room
						continue;
					}
				}

				// push room
				$rooms_info[$r['id']] = $r;
			}
		}

		// set rooms
		$av_helper->setRooms($rooms_info);

		// solutions are expected to be indexed by timestamp rather than by date
		$by_timestamp = function(array $list) {
			$indexed = [];
			foreach ($list as $ymd => $values) {
				$indexed[strtotime($ymd)] = $values;
			}

			return $indexed;
		};

		// date solutions for error code 1, room-party solutions for error codes 2 and 3
		$solutions = [];
		$booking_solutions = [];
		$split_stay_solutions = [];

		// with no rooms at all, the helper would otherwise load all of them
		if ($rooms_info) {
			if ($code === 2 || $code === 3) {
				/**
				 * Either there are no rates or no rooms for the party requested, or there are not
				 * enough rooms: suggest to split the party into a different combination of rooms.
				 */
				list(, $alternative_parties) = $av_helper->findSuggestions(3, array_keys($rooms_info));
				$booking_solutions = $by_timestamp($alternative_parties);
			} else {
				// no availability: suggest the closest dates which can fit the requested rooms
				$solutions = $by_timestamp($av_helper->findPartyDateSolutions(array_keys($rooms_info)));
			}
		}

		// availability calendar and dates range
		$suggestions = $av_helper->getAvailabilityCalendar();
		list($sug_from_ts, $sug_to_ts) = $av_helper->getSuggestionsWindow() ?: [$fromts, $tots];

		/**
		 * In case of error code 1, we try to check for some split stay solutions.
		 * 
		 * @since 	1.16.0 (J) - 1.6.0 (WP)
		 * @since 	1.18.6 (J) - 1.8.6 (WP) calculate split stay solutions prior to error code parsing.
		 */
		if ($code === 1) {
			$split_stay_solutions = $av_helper->findSplitStays($av_helper->getWindowBookedRooms());
		}

		$this->code = $code;
		$this->nights = $daysdiff;
		$this->checkin = $fromts;
		$this->checkout = $tots;
		$this->nights_requested = $nights_requested;
		$this->party = $party;
		$this->party_guests = $party_guests;
		$this->suggestions = $suggestions;
		$this->solutions = $solutions;
		$this->booking_solutions = $booking_solutions;
		$this->sug_from_ts = $sug_from_ts;
		$this->sug_to_ts = $sug_to_ts;
		$this->vbo_tn = $vbo_tn;
		$this->split_stay_solutions = $split_stay_solutions;
		//theme
		$theme = VikBooking::getTheme();
		if ($theme != 'default') {
			$thdir = VBO_SITE_PATH.DS.'themes'.DS.$theme.DS.'searchsuggestions';
			if (is_dir($thdir)) {
				$this->_setPath('template', $thdir.DS);
			}
		}
		
		/**
		 * 
		 * This view is displayed via Ajax, so the output must be buffered and echoed as JSON-encoded, then exit the process.
		 * This is to avoid printing meta data values of the head. However, we need to receive the request var getjson=1 for bc.
		 * 
		 * @since 	1.13 (J) - 1.3.1 (WP)
		 */
		$getjson = VikRequest::getInt('getjson', 0, 'request');
		if ($getjson) {
			ob_start();
			parent::display($tpl);
			$ajax_buffer = ob_get_contents();
			ob_end_clean();
			echo json_encode(array($ajax_buffer));
			exit;
		}

		parent::display($tpl);
	}
}
