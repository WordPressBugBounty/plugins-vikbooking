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
 * VikBooking transient-token model.
 *
 * @since   1.18.21 (J) - 1.8.21 (WP)
 */
class VBOModelTransienttoken extends VBOMvcModel
{
    /**
     * The database table name.
     * 
     * @var string
     */
    protected $tableName = '#__vikbooking_transient_tokens';

    /**
     * @inheritDoc
     */
    public function getItem($pk)
    {
        if (is_array($pk) && isset($pk['token'])) {
            // always convert the plain token into a hash
            $pk['token'] = hash('sha256', $pk['token']);
        }

        return parent::getItem($pk);
    }

    /**
     * @inheritDoc
     */
    public function getItems(array $clauses = [], int $start = 0, int $lim = 0, array $cols = [], array $ordering = [])
    {
        if (isset($clauses['token'])) {
            // always convert the plain token into a hash
            if (is_array($clauses['token'])) {
                $clauses['token'] = array_merge($clauses['token'], ['value' => hash('sha256', $clauses['token']['value'] ?? '----')]);
            } elseif (is_scalar($clauses['token'])) {
                $clauses['token'] = ['value' => hash('sha256', (string) $clauses['token'])];
            }
        }

        return parent::getItems($clauses, $start, $lim, $cols, $ordering);
    }

    /**
     * Attempts to get an active transient record from the given token.
     * 
     * @param   string  $token  Plain token to search for (no hashed token).
     * 
     * @return  ?object         Active and matching transient token record, or null.
     */
    public function getActiveToken(string $token)
    {
        // find matching record
        $tokenData = $this->getItem(['token' => $token]);

        if (!$tokenData) {
            // no records found
            return null;
        }

        if ((new DateTime($tokenData->expiry, new DateTimeZone('UTC'))) < (new DateTime('now', new DateTimeZone('UTC')))) {
            // token is expired
            return null;
        }

        // return the active transient token record
        return $tokenData;
    }

    /**
     * Generates and returns a unique token of 64 hexadecimal characters.
     * This is what links should be using to validate the transient.
     * 
     * @return  string
     */
    public function generateToken()
    {
        // clean expired records upon fetching a requested item
        $this->cleanExpired();

        do {
            $token = bin2hex(random_bytes(32));
        } while ($this->getItem(['token' => $token]));

        return $token;
    }

    /**
     * Builds the token expiry date string.
     * 
     * @param   int     $minutes    The transient token duration.
     * 
     * @return  string  SQL calculated date in UTC format.
     */
    public function buildExpiryDate(int $minutes)
    {
        // cap minutes to at least 1
        $minutes = max(1, $minutes);

        return JFactory::getDate('now', JFactory::getApplication()->get('offset'))
            ->modify(sprintf('+%d minutes', $minutes))
            ->toSql();
    }

    /**
     * Cleans the expired transient token records.
     * 
     * @return  bool
     */
    protected function cleanExpired()
    {
        $dbo = JFactory::getDbo();

        // delete all expired records with one single query
        $q = $dbo->getQuery(true)
            ->delete($dbo->qn($this->tableName))
            ->where($dbo->qn('expiry') . ' < ' . $dbo->q(JFactory::getDate('now')->toSql()));

        $dbo->setQuery($q);
        $dbo->execute();

        return (bool) $dbo->getAffectedRows();
    }

    /**
     * Runs before saving the given data.
     * 
     * @param   array    &$data  A reference to the data to save.
     * 
     * @return  bool     True on success, false otherwise.
     */
    protected function preflight(array &$data)
    {
        if (empty($data['id'])) {
            // we are creating a new record
            if (empty($data['token'])) {
                // generate a random token
                $data['token'] = $this->generateToken();
            }
            // always store the hash of the plain token value
            $data['token'] = hash('sha256', $data['token']);

            if (empty($data['expiry'])) {
                // give the transient a default duration of 5 minutes
                $data['expiry'] = $this->buildExpiryDate(5);
            }

            if (empty($data['scope'])) {
                // scope is mandatory to identify the transient token
                return false;
            }
        } else {
            // always unset the token to forbid any update
            unset($data['token']);
        }

        return parent::preflight($data);
    }
}
