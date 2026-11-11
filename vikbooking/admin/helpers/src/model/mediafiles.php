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
 * VikBooking Media files model.
 *
 * @since   1.18.21 (J) - 1.8.21 (WP)
 */
final class VBOModelMediafiles
{
    /** Whether guests related media files should live above the web-root directory. */
    private bool $aboveRoot = false;

    /**
     * Binds the above web-root setting.
     * 
     * @param   bool    $forceAbove     True for by-passing the configuration setting.
     */
    public function __construct(bool $forceAbove = false)
    {
        $this->aboveRoot = $forceAbove || VBOFactory::getConfig()->getBool('media_above_root', false);

        if (VBOPlatformDetection::isWordPress()) {
            VikBookingLoader::import('update.manager');
        }
    }

    /**
     * Returns an associative list of media files that could live above the web-root directory.
     * The associative list can refer to the actual paths on disk, or to the backup/mirroring paths.
     * 
     * @param   bool    $uploadPaths    True for the list of actual paths on disk, false for mirroring paths.
     * 
     * @return  array
     */
    public function getFileDirectories(bool $uploadPaths = true)
    {
        // associative list of directories whose files could live above the web-root
        $dirPaths = [
            // upload dir path for the customers check-in documents
            'checkins'  => VBO_SITE_PATH . DIRECTORY_SEPARATOR . 'helpers' . DIRECTORY_SEPARATOR . 'checkins' . DIRECTORY_SEPARATOR . 'generated',
            // upload dir path for the invoices in PDF format
            'invoices'  => VBO_SITE_PATH . DIRECTORY_SEPARATOR . 'helpers' . DIRECTORY_SEPARATOR . 'invoices' . DIRECTORY_SEPARATOR . 'generated',
            // upload dir path for the scans of the ID/Documents of the customers
            'idscans'   => VBO_ADMIN_PATH . DIRECTORY_SEPARATOR . 'resources' . DIRECTORY_SEPARATOR . 'idscans',
        ];

        if ($uploadPaths) {
            // return the associatve list where files would live on disk
            return $dirPaths;
        }

        // media files backup/mirroring directories

        if (VBOPlatformDetection::isWordPress()) {
            // get the array information of the configured upload directory
            $cmsUploadDir = wp_upload_dir();
            if (!$cmsUploadDir || empty($cmsUploadDir['basedir'])) {
                // fallback onto default paths
                return $dirPaths;
            }

            return [
                // upload dir path for the the customers check-in documents
                'checkins'  => $cmsUploadDir['basedir'] . DIRECTORY_SEPARATOR . 'vikbooking' . DIRECTORY_SEPARATOR . 'checkins',
                // upload dir path for the invoices in PDF format
                'invoices'  => $cmsUploadDir['basedir'] . DIRECTORY_SEPARATOR . 'vikbooking' . DIRECTORY_SEPARATOR . 'invoices',
                // upload dir path for the scans of the ID/Documents of the customers
                'idscans'   => $cmsUploadDir['basedir'] . DIRECTORY_SEPARATOR . 'vikbooking' . DIRECTORY_SEPARATOR . 'idscans',
            ];
        }

        // fallback onto default paths
        return $dirPaths;
    }

    /**
     * Returns an associative list of media files base URIs.
     * 
     * @return  array
     */
    public function getFileBaseUrls()
    {
        return [
            'checkins'  => VBO_SITE_URI . 'helpers/checkins/generated/',
            'invoices'  => VBO_SITE_URI . 'helpers/invoices/generated/',
            'idscans'   => VBO_ADMIN_URI . 'resources/idscans/',
        ];
    }

    /**
     * Tells if a media type is supported.
     * 
     * @param   string  $mediaType  The media type to evaluate.
     * 
     * @return  bool
     */
    public function isMediaTypeSupported(string $mediaType)
    {
        $fileDirectories = $this->getFileDirectories();

        return isset($fileDirectories[$mediaType]);
    }

    /**
     * Returns the above web-root base directory path, if writeable.
     * Attempts to read the highest top-level directory above the CMS base path.
     * 
     * @return  ?string     Writeable directory path or null.
     */
    public function getAboveRootBasePath()
    {
        if (!$this->aboveRoot) {
            return null;
        }

        // rely on user-provided above-root path, which may not be
        // a parent directory of the web-root or CMS installation base path
        $customPath = VBOFactory::getConfig()->getString('media_above_root_path', '');
        if ($customPath && is_dir($customPath) && is_writable($customPath)) {
            return $customPath;
        }

        // get CMS base installation path (same value for web requests and CLI/cron, so the result is deterministic)
        $cmsBasePath = VBOFactory::getPlatform()->getUri()->getAbsolutePath();

        // keep climbing ancestors from CMS base installation path for as long as they are writeable
        $writable = [];
        while (true) {
            // climb ancestor directory
            $cmsBasePath .= DIRECTORY_SEPARATOR . '..';

            // open_basedir may forbid reading ancestors above the allowed paths, and that's the
            // expected stop condition - suppress the warning that may be emitted
            $ancestorPath = @realpath($cmsBasePath);
            if (!$ancestorPath || !is_dir($ancestorPath) || !is_writable($ancestorPath)) {
                // break the loop
                break;
            }

            // collect existing and writeable ancestor path
            $writable[] = $ancestorPath;

            if (dirname($ancestorPath) === $ancestorPath) {
                // filesystem root directory hit, prevent loops
                break;
            }
        }

        // never use the filesystem root directory
        if ($writable && dirname(end($writable)) === end($writable)) {
            array_pop($writable);
        }

        // highest writeable path above the CMS base path, if any
        $candidate = $writable ? end($writable) : null;

        if (!$candidate) {
            return null;
        }

        // when the web-root is known (web requests), refuse a path that is the web-root or lives inside it
        $rawDocumentRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
        $documentRoot = $rawDocumentRoot ? realpath($rawDocumentRoot) : false;

        if ($documentRoot && strpos($candidate . DIRECTORY_SEPARATOR, rtrim($documentRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR) === 0) {
            // the path is not above the web-root
            return null;
        }

        return $candidate;
    }

    /**
     * Writes a deny-all .htaccess and an empty index.html onto the given directory, if missing.
     * The .htaccess is honoured by Apache and LiteSpeed, the index.html prevents directory listings.
     * 
     * @param   string  $dirPath    The directory to protect.
     * 
     * @return  void
     */
    private function protectDirectory(string $dirPath)
    {
        $htaccess = $dirPath . DIRECTORY_SEPARATOR . '.htaccess';
        if (!is_file($htaccess)) {
            @file_put_contents(
                $htaccess,
                "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder deny,allow\n\tDeny from all\n</IfModule>\n"
            );
        }

        $index = $dirPath . DIRECTORY_SEPARATOR . 'index.html';
        if (!is_file($index)) {
            @file_put_contents($index, '<html><body bgcolor="#ffffff"></body></html>');
        }
    }

    /**
     * Returns the above web-root media files directory path, if available.
     * 
     * @param   bool     $installDirs   True to create the required sub-directories.
     * 
     * @return  ?string  Writeable media files directory path or null.
     */
    public function getAboveRootMediaPath(bool $installDirs = false)
    {
        $path = $this->getAboveRootBasePath();

        if (!$path) {
            return null;
        }

        $mediaPath = $path . DIRECTORY_SEPARATOR . VBO_ABOVE_ROOT_DIRNAME;

        $justCreated = false;

        if (!is_dir($mediaPath)) {
            if (!JFolder::create($mediaPath)) {
                // could not create the directory
                return null;
            }
            $justCreated = true;
        }

        if (!is_writable($mediaPath)) {
            // directory is not writeable
            return null;
        }

        if ($installDirs || $justCreated) {
            // defense in depth, in case the directory is reachable through the web server after all
            $this->protectDirectory($mediaPath);
        }

        if ($installDirs) {
            foreach ($this->getFileDirectories() as $mediaType => $mediaUnderRootPath) {
                // create required sub-directory above the web-root path
                $dirPath = $mediaPath . DIRECTORY_SEPARATOR . $mediaType;
                if (!is_dir($dirPath) && !JFolder::create($dirPath)) {
                    // abort on error
                    return null;
                }
            }
        }

        return $mediaPath;
    }

    /**
     * Given a path to a media file, attempts to convert it into the above-root path.
     * 
     * @param   string    $filePath   The initial file path under the web-root directory.
     * 
     * @return  ?string   Converted file path above the web-root, or null.
     */
    public function convertPath(string $filePath)
    {
        // ensure the above-root path is available
        $mediaPath = $this->getAboveRootMediaPath();

        if (!$mediaPath) {
            return null;
        }

        foreach ($this->getFileDirectories() as $mediaType => $mediaUnderRootPath) {
            // identify if file path contains known guests related data to be moved above the web-root path
            if (strpos($filePath, $mediaUnderRootPath) !== false) {
                // match found, build converted file path
                $convertedPath = $mediaPath . DIRECTORY_SEPARATOR . $mediaType . DIRECTORY_SEPARATOR . basename($filePath);
                return is_file($convertedPath) ? $convertedPath : null;
            }
        }

        return null;
    }

    /**
     * Given a path to a media file, attempts to build the URI to render the file above the web-root.
     * 
     * @param   string    $filePath   The initial file path under the web-root directory.
     * @param   string    $client     Either "auto", "administrator" or "site" for routing the URI.
     * @param   string    $action     Either "render" or "download".
     * 
     * @return  ?string   URI to render the file from the above the web-root directory, or null.
     */
    public function getUriFromPath(string $filePath, string $client = 'auto', string $action = 'download')
    {
        // make sure the file is available above the web-root
        $convertedPath = $this->convertPath($filePath);

        if (!$convertedPath) {
            return null;
        }

        $foundMediaName = basename($convertedPath);
        $foundMediaType = basename(dirname($convertedPath));

        if (!$this->isMediaTypeSupported($foundMediaType)) {
            return null;
        }

        $client = in_array($client, ['auto', 'administrator', 'site']) ? $client : 'auto';

        if ($client === 'auto') {
            $client = JFactory::getApplication()->isClient('site') ? 'site' : 'administrator';
        }

        $action = in_array($action, ['render', 'download']) ? $action : 'download';

        $uriPlatform = VBOFactory::getPlatform()->getUri();

        if ($client === 'administrator') {
            // build back-end URI (with CSRF token)
            $fileUri = $uriPlatform->admin(sprintf('index.php?option=com_vikbooking&task=mediafiles.%s&media_type=%s&media_name=%s', $action, $foundMediaType, $foundMediaName));
            $fileUri = $uriPlatform->addCSRF($fileUri);
        } else {
            // build front-end URI (with expiring transient token)
            $transientModel = VBOMvcModel::getInstance('transienttoken');
            $transientToken = $transientModel->generateToken();
            $saved = $transientModel->save([
                'token'  => $transientToken,
                'scope'  => implode('-', [$foundMediaType, $foundMediaName]),
                'expiry' => $transientModel->buildExpiryDate(60),
            ]);
            if (!$saved) {
                // could not store the transient token
                return null;
            }
            $fileUri = $uriPlatform->route(sprintf(
                'index.php?option=com_vikbooking&view=tinyurl&task=mediafiles.%s&media_type=%s&media_name=%s&tk=%s',
                $action,
                $foundMediaType,
                $foundMediaName,
                $transientToken
            ));
        }

        return $fileUri;
    }

    /**
     * Recovers the path and details of a known and existing guest media file.
     * 
     * @param   string  $type   The media file type (known sub-directory).
     * @param   string  $name   The media file basename to look for.
     * 
     * @return  array   File data list of path, mime, size and name.
     * 
     * @throws  Exception
     */
    public function recoverFileData(string $type, string $name)
    {
        // ensure the above-root path is available
        $mediaPath = $this->getAboveRootMediaPath();

        if (!$mediaPath) {
            throw new Exception('Could not recover path.', 500);
        }

        // make sure the media type is supported
        if (!$this->isMediaTypeSupported($type)) {
            throw new Exception('Invalid media type.', 400);
        }

        if ($name === '' || preg_match('/[\\x00-\\x1F]/', $name)) {
            // empty names or control characters (including null bytes) are never valid
            throw new Exception('Not found.', 404);
        }

        // build file path
        $baseDir  = realpath($mediaPath . DIRECTORY_SEPARATOR . $type);
        $filePath = realpath($mediaPath . DIRECTORY_SEPARATOR . $type . DIRECTORY_SEPARATOR . basename($name));

        if (!$baseDir || !$filePath || !is_file($filePath) || !is_readable($filePath)) {
            throw new Exception('Not found.', 404);
        }

        if (strpos($filePath, $baseDir . DIRECTORY_SEPARATOR) !== 0) {
            // resolved path (i.e. a symlink) escapes the media type directory
            throw new Exception('Not found.', 404);
        }

        // list of allowed extensions and related type
        $allowed = [
            'pdf'  => 'application/pdf',
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
        ];

        // get file extension and mime type
        $ext  = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        $mime = $allowed[$ext] ?? null;

        if (!$mime) {
            throw new Exception('Unsupported media type.', 415);
        }

        // read file size and basename
        $fileSize = filesize($filePath);
        $fileName = basename($filePath);

        // return the information of the existing file above the web-root
        return [
            $filePath,
            $mime,
            $fileSize,
            $fileName,
        ];
    }

    /**
     * Builds the URL for displaying a known media file.
     * 
     * @param   string  $mediaId     Supported media identifier.
     * @param   string  $fileName    The media file name to look for.
     * 
     * @return  string  The URL for displaying inline the media file.
     */
    public function buildMediaUrl(string $mediaId, string $fileName)
    {
        // make sure the media ID is known and file name is not empty
        if (!$this->isMediaTypeSupported($mediaId) || empty($fileName)) {
            return '';
        }

        // build media file base URL and path
        $baseUrl = $this->getFileBaseUrls()[$mediaId] ?? null;
        $basePath = $this->getFileDirectories()[$mediaId] ?? null;
        if (!$baseUrl || !$basePath) {
            return '';
        }

        // build fallback (under web-root) URL and path
        $fallbackUrl = $baseUrl . basename($fileName);
        $fallbackPath = implode(DIRECTORY_SEPARATOR, [$basePath, basename($fileName)]);

        // ensure the above-root path is available
        $mediaPath = $this->getAboveRootMediaPath();

        if (!$mediaPath) {
            // use fallback URL
            return $fallbackUrl;
        }

        try {
            // recover file data
            $fileData = $this->recoverFileData($mediaId, basename($fileName));

            // extract data from list
            list($filePath, $fileMime, $fileSize, $fileName) = $fileData;
        } catch (Exception $e) {
            // use fallback URL (which may lead to a 404 status code)
            return $fallbackUrl;
        }

        // get media file render URL
        $downloadUrl = $this->getUriFromPath($fallbackPath, 'auto', 'render');

        return $downloadUrl ?: $fallbackUrl;
    }

    /**
     * Builds the path for handling a known media file.
     * 
     * @param   string  $mediaId     Supported media identifier.
     * @param   string  $fileName    The media file name to look for.
     * 
     * @return  string  The path for handling the media file.
     */
    public function buildMediaPath(string $mediaId, string $fileName)
    {
        // make sure the media ID is known and file name is not empty
        if (!$this->isMediaTypeSupported($mediaId) || empty($fileName)) {
            return '';
        }

        // build media file base path
        $basePath = $this->getFileDirectories()[$mediaId] ?? null;
        if (!$basePath) {
            return '';
        }

        // build fallback (under web-root) path
        $fallbackPath = implode(DIRECTORY_SEPARATOR, [$basePath, basename($fileName)]);

        // ensure the above-root path is available
        $mediaPath = $this->getAboveRootMediaPath();

        if (!$mediaPath) {
            // use fallback path
            return $fallbackPath;
        }

        try {
            // recover file data
            $fileData = $this->recoverFileData($mediaId, basename($fileName));

            // extract data from list
            list($filePath, $fileMime, $fileSize, $fileName) = $fileData;
        } catch (Exception $e) {
            // use fallback path (which may lead to a 404 status code)
            return $fallbackPath;
        }

        // return the validated file path above web-root
        return $filePath;
    }

    /**
     * Builds the URL for displaying an invoice.
     * 
     * @param   string  $invoiceFileName    The invoice record file name.
     * 
     * @return  string  The URL for displaying inline the invoice.
     */
    public function buildInvoiceUrl(string $invoiceFileName)
    {
        return $this->buildMediaUrl('invoices', $invoiceFileName);
    }

    /**
     * Builds the path for handling an invoice file.
     * 
     * @param   string  $invoiceFileName    The invoice record file name.
     * 
     * @return  string  The path for handling the invoice.
     */
    public function buildInvoicePath(string $invoiceFileName)
    {
        return $this->buildMediaPath('invoices', $invoiceFileName);
    }

    /**
     * Given a file path under the web-root directory, detects whether this
     * should be moved onto the above web-root media files directory.
     * 
     * @param   string  $filePath    The file path to disk that may be moved above the web-root.
     * @param   bool    $unlinkFile  True for not keeping a copy of the moved file under the web-root.
     * 
     * @return  bool    True if the media file needed to be moved, and if it was moved successfully.
     */
    public function moveMediaFile(string $filePath, bool $unlinkFile = true)
    {
        if (!is_file($filePath)) {
            // do not proceed
            return false;
        }

        // ensure the above-root path is available
        $mediaPath = $this->getAboveRootMediaPath(true);

        if (!$mediaPath) {
            // fallback onto CMS related operations
            if (VBOPlatformDetection::isWordPress()) {
                // trigger (legacy) files mirroring
                return (bool) VikBookingUpdateManager::triggerUploadBackup($filePath);
            }

            // do nothing otherwise
            return false;
        }

        // initial file moving flag
        $fileMoved = false;

        foreach ($this->getFileDirectories() as $mediaType => $mediaUnderRootPath) {
            // identify if file path contains known guests related data to be moved above the web-root path
            if (strpos($filePath, $mediaUnderRootPath) !== false) {
                // match found, move file above the web-root
                $fileMoved = JFile::copy($filePath, $mediaPath . DIRECTORY_SEPARATOR . $mediaType . DIRECTORY_SEPARATOR . basename($filePath));
                break;
            }
        }

        if ($fileMoved && $unlinkFile) {
            // delete disk copy
            unlink($filePath);
        }

        return (bool) $fileMoved;
    }

    /**
     * Attempts to moves all guest media files above the web-root directory.
     * 
     * @return  ?bool   True on success, false on error, null if operation did nothing.
     */
    public function moveAllFilesAboveWebRoot()
    {
        // ensure the above-root path is available
        $aboveRootPath = $this->getAboveRootMediaPath(true);

        if (!$aboveRootPath) {
            // this is an error
            return false;
        }

        $filesInvolved = 0;

        foreach ($this->getFileDirectories() as $mediaType => $mediaPath) {
            // read all media files under the current directory (under the web-root)
            $files = JFolder::files($mediaPath, '\.(pdf|jpe?g|png)$', $recursive = false, $fullpath = true);
            foreach ($files as $copyFile) {
                $fileMoved = JFile::copy($copyFile, $aboveRootPath . DIRECTORY_SEPARATOR . $mediaType . DIRECTORY_SEPARATOR . basename($copyFile));
                if ($fileMoved) {
                    // increase counter
                    $filesInvolved++;
                    // delete copied file from under the web-root directory
                    unlink($copyFile);
                    if (VBOPlatformDetection::isWordPress()) {
                        // trigger (legacy) files mirroring for deletion
                        VikBookingUpdateManager::triggerDeletionBackup($copyFile);
                    }
                }
            }
        }

        // return true only if some files were moved
        return $filesInvolved ? true : null;
    }

    /**
     * Attempts to moves all guest media files under the web-root directory.
     * 
     * @return  ?bool   True on success, false on error, null if operation did nothing.
     */
    public function moveAllFilesUnderWebRoot()
    {
        // ensure the above-root path is available
        $aboveRootPath = $this->getAboveRootMediaPath(true);

        if (!$aboveRootPath) {
            // nothing to move
            return null;
        }

        $filesInvolved = 0;

        foreach ($this->getFileDirectories() as $mediaType => $mediaPath) {
            // read all media files under the current directory (above the web-root)
            $files = JFolder::files($aboveRootPath . DIRECTORY_SEPARATOR . $mediaType, '\.(pdf|jpe?g|png)$', $recursive = false, $fullpath = true);
            foreach ($files as $copyFile) {
                $fileMoved = JFile::copy($copyFile, $mediaPath . DIRECTORY_SEPARATOR . basename($copyFile));
                if ($fileMoved) {
                    // increase counter
                    $filesInvolved++;
                    // delete copied file from above the web-root directory
                    unlink($copyFile);
                    if (VBOPlatformDetection::isWordPress()) {
                        // trigger (legacy) files mirroring
                        VikBookingUpdateManager::triggerUploadBackup($mediaPath . DIRECTORY_SEPARATOR . basename($copyFile));
                    }
                }
            }
        }

        // return true only if some files were moved
        return $filesInvolved ? true : null;
    }

    /**
     * Given a file path under the web-root directory, attempts to delete it.
     * 
     * @param   string  $filePath    The file path on disk that may live above the web-root.
     * 
     * @return  bool    True if the media file was deleted.
     */
    public function deleteMediaFile(string $filePath)
    {
        // accept only real paths
        $filePath = realpath($filePath);

        if (!$filePath) {
            return false;
        }

        // identify media data
        $mediaTypeDir = null;
        $basePath = null;
        $mediaFileName = basename($filePath);

        foreach ($this->getFileDirectories() as $mediaType => $mediaUnderRootPath) {
            // check if file path belongs to a known directory
            if (strpos($filePath, $mediaUnderRootPath) !== false) {
                // match found
                $mediaTypeDir = $mediaType;
                $basePath = $mediaUnderRootPath;
                break;
            }
        }

        if (!$mediaTypeDir || !$basePath) {
            return false;
        }

        try {
            // recover file data
            $fileData = $this->recoverFileData($mediaTypeDir, $mediaFileName);

            // extract data from list
            list($fullPath, $fileMime, $fileSize, $fileName) = $fileData;
        } catch (Exception $e) {
            // fallback onto under web-root directory
            $localFilePath = realpath($basePath . DIRECTORY_SEPARATOR . $mediaFileName);
            if (!$localFilePath || !is_file($localFilePath)) {
                // abort
                return false;
            }

            // delete known file from disk
            unlink($localFilePath);

            if (VBOPlatformDetection::isWordPress()) {
                // trigger (legacy) files mirroring for deletion
                VikBookingUpdateManager::triggerDeletionBackup($localFilePath);
            }

            // process completed
            return true;
        }

        if (!is_file($fullPath)) {
            // do not proceed
            return false;
        }

        // delete known file from above web-root directory
        unlink($fullPath);

        // process completed
        return true;
    }
}
