<?php
/** 
 * @package     VikBooking
 * @subpackage  core
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2026 E4J s.r.l. All Rights Reserved.
 * @license     http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 * @link        https://vikwp.com
 */

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

/**
 * VikBooking media-files controller (admin).
 *
 * @since   1.18.21 (J) - 1.8.21 (WP)
 */
class VikBookingControllerMediafiles extends JControllerAdmin
{
    /**
     * Preparation for displaying or downloading a media file.
     * 
     * @return  void
     */
    protected function preflight()
    {
        $app = JFactory::getApplication();

        if (!JSession::checkToken('get')) {
            // missing CSRF-proof token
            VBOHttpDocument::getInstance($app)->close(403, JText::translate('JINVALID_TOKEN'));
        }

        if (!JFactory::getUser()->authorise('core.vbo.bookings', 'com_vikbooking')) {
            VBOHttpDocument::getInstance($app)->close(403, JText::translate('JERROR_ALERTNOAUTHOR'));
        }

        $mediaType = $app->input->getString('media_type', '');
        $mediaName = $app->input->getString('media_name', '');

        if (!$mediaType || !$mediaName) {
            VBOHttpDocument::getInstance($app)->close(400, 'Missing media data.');
        }

        // clean any buffered output
        while (ob_get_level()) {
            ob_end_clean();
        }
    }

    /**
     * Task for displaying inline a guest media file.
     * 
     * @return  void
     */
    public function render()
    {
        // run preflight
        $this->preflight();

        $app = JFactory::getApplication();

        // access model
        $model = new VBOModelMediafiles;

        try {
            // recover file data
            $fileData = $model->recoverFileData($app->input->getString('media_type', ''), $app->input->getString('media_name', ''));

            // extract data from list
            list($filePath, $fileMime, $fileSize, $fileName) = $fileData;
        } catch (Exception $e) {
            // propagate the error
            VBOHttpDocument::getInstance($app)->close($e->getCode(), $e->getMessage());
        }

        // set necessary headers for rendering the file content (display inline)
        header('Content-Type: ' . $fileMime);
        header('Content-Length: ' . $fileSize);
        header('Content-Disposition: inline; filename="' . rawurlencode($fileName) . '"');
        if (strpos($fileMime, 'image/') === 0) {
            header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; sandbox");
        }
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, max-age=0');
        header('Pragma: no-cache');

        readfile($filePath);
        exit;
    }

    /**
     * Task for downloading a guest media file.
     * 
     * @return  void
     */
    public function download()
    {
        // run preflight
        $this->preflight();

        $app = JFactory::getApplication();

        // access model
        $model = new VBOModelMediafiles;

        try {
            // recover file data
            $fileData = $model->recoverFileData($app->input->getString('media_type', ''), $app->input->getString('media_name', ''));

            // extract data from list
            list($filePath, $fileMime, $fileSize, $fileName) = $fileData;
        } catch (Exception $e) {
            // propagate the error
            VBOHttpDocument::getInstance($app)->close($e->getCode(), $e->getMessage());
        }

        // set necessary headers for forcing the download of the file
        header('Content-Description: File Transfer');
        header('Content-Type: ' . $fileMime);
        header('Content-Length: ' . $fileSize);
        header(
            'Content-Disposition: attachment; filename="' . addslashes($fileName) . '"; ' .
            "filename*=UTF-8''" . rawurlencode($fileName)
        );
        header('X-Content-Type-Options: nosniff');
        header('Content-Transfer-Encoding: binary');
        header('Cache-Control: private, no-store, max-age=0');
        header('Pragma: no-cache');

        readfile($filePath);
        exit;
    }
}
