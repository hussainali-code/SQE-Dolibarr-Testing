<?php
/**
 * ScriptedDB — a test double for Dolibarr's database driver.
 *
 * WHY: MouvementStock::_create() talks to the database directly ($this->db->query(...)).
 * To unit-test the REAL Dolibarr business logic without a running MariaDB we replace
 * the driver with this subclass of the real DoliDBMysqli driver that:
 *   - never opens a connection (constructor overridden),
 *   - answers SELECT queries from rules we "script" in each test (regex => rows),
 *   - can be told to FAIL a query (regex => false) so error branches can be reached,
 *   - records every SQL statement so tests can assert on what would be written
 *     (e.g. "UPDATE llx_product_stock SET reel = 6") — this is how unit tests check
 *     post-conditions such as the new stock balance.
 *
 * Owner: 24i-3029 (Member 1)
 */

namespace SQE\Tests\Unit\Support;

require_once DOL_DOCUMENT_ROOT . '/core/db/mysqli.class.php';

class ScriptedDB extends \DoliDBMysqli
{
    /** @var array<int, array{0:string,1:mixed}> list of [regex, result] */
    private array $rules = [];

    /** @var string[] every SQL statement received, in order */
    public array $log = [];

    /** @var int counter used for last_insert_id() */
    public int $nextInsertId = 100;

    /** @var array<string,int> forced last_insert_id() per table, e.g. ['llx_product_stock' => 0] */
    public array $insertIdFor = [];

    /** @var int transaction depth seen by begin/commit/rollback */
    public int $commits = 0;
    public int $rollbacks = 0;

    public function __construct()
    {
        // Do NOT call parent::__construct(): that would open a real mysqli connection.
        $this->type = 'mysqli';
        $this->connected = true;
        $this->database_selected = true;
        $this->database_name = 'fake';
        $this->prefix_db = 'llx_';
        $this->forcecharset = 'utf8';
        $this->forcecollate = 'utf8_unicode_ci';
    }

    /**
     * Script the answer to queries whose SQL matches $regex.
     * $result: array of rows (each row = associative array or object) or false to simulate a SQL error.
     * Later rules take priority over earlier ones (so a test can override defaults).
     */
    public function on(string $regex, $result): self
    {
        array_unshift($this->rules, [$regex, $result]);
        return $this;
    }

    /** Return all logged statements matching $regex. */
    public function queriesMatching(string $regex): array
    {
        return array_values(array_filter($this->log, fn ($q) => preg_match($regex, $q) === 1));
    }

    // ------------------------------------------------------------------ driver API

    public function query($query, $usesavepoint = 0, $type = 'auto', $result_mode = 0)
    {
        $query = trim(preg_replace('/\s+/', ' ', $query));
        $this->log[] = $query;
        $this->lastquery = $query;

        foreach ($this->rules as [$regex, $result]) {
            if (preg_match($regex, $query) === 1) {
                if ($result === false) {
                    $this->lasterror = 'Simulated SQL error for: ' . $query;
                    $this->lastqueryerror = $query;
                    $this->lasterrno = 'DB_ERROR_SIMULATED';
                    return false;
                }
                return new ScriptedResult($result);
            }
        }
        // Unscripted SELECT => empty result set. Unscripted write => success.
        return new ScriptedResult([]);
    }

    public function fetch_object($resultset)
    {
        return ($resultset instanceof ScriptedResult) ? $resultset->nextObject() : false;
    }

    public function fetch_array($resultset)
    {
        $o = $this->fetch_object($resultset);
        return $o ? (array) $o : null;
    }

    public function fetch_row($resultset)
    {
        $a = $this->fetch_array($resultset);
        return $a ? array_values($a) : null;
    }

    public function num_rows($resultset)
    {
        return ($resultset instanceof ScriptedResult) ? $resultset->count() : 0;
    }

    public function affected_rows($resultset)
    {
        return 1;
    }

    public function free($resultset = null)
    {
    }

    public function escape($stringtoencode)
    {
        return addslashes((string) $stringtoencode);
    }

    public function escapeforlike($stringtoencode)
    {
        return str_replace(['\\', '_', '%'], ['\\\\', '\_', '\%'], (string) $stringtoencode);
    }

    public function last_insert_id($tab, $fieldid = 'rowid')
    {
        if (array_key_exists($tab, $this->insertIdFor)) {
            return $this->insertIdFor[$tab];
        }
        return $this->nextInsertId++;
    }

    public function begin($textinlog = '')
    {
        $this->transaction_opened++;
        return 1;
    }

    public function commit($log = '')
    {
        $this->commits++;
        $this->transaction_opened--;
        return 1;
    }

    public function rollback($log = '')
    {
        $this->rollbacks++;
        $this->transaction_opened--;
        return 1;
    }

    public function lasterror()
    {
        return $this->lasterror ?? '';
    }

    public function error()
    {
        return $this->lasterror ?? '';
    }

    public function errno()
    {
        return $this->lasterrno ?? '';
    }

    public function close()
    {
        return true;
    }
}

/** Minimal result-set object returned by ScriptedDB::query(). */
class ScriptedResult
{
    private array $rows;
    private int $pos = 0;

    public function __construct(array $rows)
    {
        $this->rows = array_map(fn ($r) => (object) $r, array_values($rows));
    }

    public function nextObject()
    {
        return $this->rows[$this->pos++] ?? false;
    }

    public function count(): int
    {
        return count($this->rows);
    }
}
