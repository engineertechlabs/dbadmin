<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Deterministic, dialect- and schema-aware SQL auto-corrector and error-driven query fixer.
 * Operates locally without external AI models or network calls.
 */
final class SqlAssistantService
{
    private const KEYWORD_TYPOS = [
        'SELEC' => 'SELECT',
        'SELCT' => 'SELECT',
        'SLECT' => 'SELECT',
        'SEELCT' => 'SELECT',
        'DISTNCT' => 'DISTINCT',
        'DISTICT' => 'DISTINCT',
        'FOM' => 'FROM',
        'FRM' => 'FROM',
        'FRON' => 'FROM',
        'FORM' => 'FROM',
        'FRMO' => 'FROM',
        'WHRE' => 'WHERE',
        'WHER' => 'WHERE',
        'WHR' => 'WHERE',
        'WEHRE' => 'WHERE',
        'GROPU' => 'GROUP',
        'GRUP' => 'GROUP',
        'ODER' => 'ORDER',
        'ORDR' => 'ORDER',
        'OERDER' => 'ORDER',
        'HAVNG' => 'HAVING',
        'LIMT' => 'LIMIT',
        'LMIT' => 'LIMIT',
        'OFSET' => 'OFFSET',
        'OFFST' => 'OFFSET',
        'INSRET' => 'INSERT',
        'INSRT' => 'INSERT',
        'ITNO' => 'INTO',
        'VALUS' => 'VALUES',
        'VLAUES' => 'VALUES',
        'UPADTE' => 'UPDATE',
        'UPDAE' => 'UPDATE',
        'UPDAT' => 'UPDATE',
        'DELEET' => 'DELETE',
        'DELTE' => 'DELETE',
        'DELET' => 'DELETE',
        'CREAT' => 'CREATE',
        'TABEL' => 'TABLE',
        'DATABSE' => 'DATABASE',
        'DATABAS' => 'DATABASE',
        'INNR' => 'INNER',
        'LFT' => 'LEFT',
        'RGHT' => 'RIGHT',
        'JOING' => 'JOIN',
        'JION' => 'JOIN',
        'BETWEN' => 'BETWEEN',
        'BETWEEEN' => 'BETWEEN',
        'EXSTIS' => 'EXISTS',
        'EXSITS' => 'EXISTS',
        'NLUL' => 'NULL',
        'NUL' => 'NULL',
        'TRUNCTE' => 'TRUNCATE',
        'ALETR' => 'ALTER',
        'DROPP' => 'DROP',
        'REFRENCES' => 'REFERENCES',
        'PRIMRY' => 'PRIMARY',
        'FORIEGN' => 'FOREIGN',
    ];

    private const SQL_KEYWORDS = [
        'SELECT', 'DISTINCT', 'FROM', 'WHERE', 'AND', 'OR', 'NOT', 'IN', 'IS', 'NULL',
        'AS', 'ON', 'USING', 'JOIN', 'INNER', 'LEFT', 'RIGHT', 'FULL', 'OUTER', 'CROSS',
        'GROUP', 'BY', 'HAVING', 'ORDER', 'ASC', 'DESC', 'LIMIT', 'OFFSET', 'FETCH',
        'INSERT', 'INTO', 'VALUES', 'UPDATE', 'SET', 'DELETE', 'CREATE', 'ALTER', 'DROP',
        'TABLE', 'VIEW', 'INDEX', 'DATABASE', 'SCHEMA', 'IF', 'EXISTS', 'CASE', 'WHEN',
        'THEN', 'ELSE', 'END', 'CAST', 'COALESCE', 'IFNULL', 'COUNT', 'SUM', 'AVG',
        'MIN', 'MAX', 'LIKE', 'ILIKE', 'BETWEEN', 'UNION', 'ALL', 'EXCEPT', 'INTERSECT',
        'TRUE', 'FALSE', 'DEFAULT', 'PRIMARY', 'KEY', 'FOREIGN', 'REFERENCES', 'UNIQUE',
        'CHECK', 'CONSTRAINT', 'SHOW', 'DESCRIBE', 'EXPLAIN', 'ANALYZE', 'WITH', 'RETURNING',
        'NOW', 'CURRENT_TIMESTAMP', 'CURRENT_DATE', 'CURRENT_TIME', 'LOWER', 'UPPER',
        'TRIM', 'LENGTH', 'SUBSTRING', 'CONCAT', 'GROUP_CONCAT', 'STRING_AGG', 'TRUNCATE',
    ];

    /**
     * Automatically corrects dialect syntax, typos, quoting, and schema identifiers.
     *
     * @param array{tables?: array<string, string[]>} $schemaMetadata
     * @return array{sql: string, changed: bool, changes: string[], warnings: string[]}
     */
    public function autoCorrect(string $sql, string $driverName, array $schemaMetadata = []): array
    {
        $original = $sql;
        $trimmed = trim($sql);
        if ($trimmed === '') {
            return [
                'sql' => $sql,
                'changed' => false,
                'changes' => [],
                'warnings' => ['Enter a SQL query first.'],
            ];
        }

        $changes = [];
        $warnings = [];
        $tablesMap = $this->normalizeTablesMap($schemaMetadata['tables'] ?? []);

        // 1. Protect strings, comments, and PostgreSQL dollar-quoted literals
        [$masked, $placeholders] = $this->maskLiteralsAndComments($trimmed, $driverName);

        // 2. Fix common & contextual keyword typos outside protected segments
        $masked = $this->fixKeywordTypos($masked, $changes, $tablesMap);

        // 3. Fix common structural syntax glitches (duplicate keywords, trailing comma, ==)
        $masked = $this->fixStructuralSyntax($masked, $changes);

        // 4. Dialect-specific translations
        if ($driverName === 'pgsql') {
            $masked = $this->translateToPostgres($masked, $placeholders, $changes, $warnings);
        } else {
            $masked = $this->translateToMariaDb($masked, $placeholders, $changes, $warnings);
        }

        // 5. Fuzzy-match table and column identifiers against live schema metadata
        if (!empty($tablesMap)) {
            $masked = $this->correctSchemaIdentifiers($masked, $driverName, $tablesMap, $changes);
        }

        // 6. Unmask protected segments
        $result = $this->unmask($masked, $placeholders);

        // 7. Ensure trailing semicolon on single/final statement if missing
        $rTrimmed = rtrim($result);
        if ($rTrimmed !== '' && !str_ends_with($rTrimmed, ';')) {
            $result = $rTrimmed . ';';
            $changes[] = 'Added trailing semicolon.';
        }

        // 8. Check unbalanced quotes or parentheses
        $this->checkBalance($result, $driverName, $warnings);

        $changes = array_values(array_unique($changes));
        $warnings = array_values(array_unique($warnings));

        return [
            'sql' => $result,
            'changed' => trim($result) !== trim($original),
            'changes' => $changes,
            'warnings' => $warnings,
        ];
    }

    /**
     * Repairs a failed SQL query using the database error message, dialect rules, and schema metadata.
     *
     * @param array{tables?: array<string, string[]>} $schemaMetadata
     * @return array{sql: string, fixed: bool, changes: string[], warnings: string[], explanation: string}
     */
    public function fixQueryFromError(
        string $sql,
        string $error,
        string $driverName,
        array $schemaMetadata = []
    ): array {
        $changes = [];
        $warnings = [];
        $tablesMap = $this->normalizeTablesMap($schemaMetadata['tables'] ?? []);

        // First run general autoCorrect so dialect & obvious typos are resolved
        $auto = $this->autoCorrect($sql, $driverName, $schemaMetadata);
        $current = $auto['sql'];
        $changes = array_merge($changes, $auto['changes']);
        $warnings = array_merge($warnings, $auto['warnings']);

        [$masked, $placeholders] = $this->maskLiteralsAndComments($current, $driverName);

        // Error Pattern 1: PostgreSQL double-quoted string literal ("value" treated as column)
        if ($driverName === 'pgsql' && preg_match('/column\s+"([^"]+)"\s+does not exist/i', $error, $m)) {
            $badCol = $m[1];
            $allCols = $this->collectAllColumns($tablesMap);
            $matchedCol = $this->fuzzyMatch($badCol, $allCols);
            if ($matchedCol !== null) {
                $masked = $this->replaceIdentifierToken($masked, $placeholders, $badCol, $matchedCol, $driverName);
                $changes[] = "Replaced unknown column \"{$badCol}\" with \"{$matchedCol}\".";
            } else {
                // Likely intended as a string literal rather than a column identifier
                foreach ($placeholders as $token => $rawVal) {
                    if ($rawVal === '"' . $badCol . '"') {
                        $placeholders[$token] = "'" . str_replace("'", "''", $badCol) . "'";
                        $changes[] = "Converted double-quoted \"{$badCol}\" to single-quoted string literal '{$badCol}' for PostgreSQL.";
                    }
                }
            }
        }

        // Error Pattern 2: MariaDB Unknown column 'x'
        if (preg_match("/Unknown column '([^']+)' in/i", $error, $m)) {
            $badCol = $m[1];
            $colOnly = str_contains($badCol, '.') ? substr($badCol, strrpos($badCol, '.') + 1) : $badCol;
            $candidateCols = $this->collectCandidateColumns($masked, $tablesMap);
            $matchedCol = $this->fuzzyMatch($colOnly, $candidateCols);
            if ($matchedCol !== null) {
                $masked = $this->replaceIdentifierToken($masked, $placeholders, $colOnly, $matchedCol, $driverName);
                $changes[] = "Replaced unknown column '{$colOnly}' with '{$matchedCol}'.";
            } else {
                $warnings[] = "Column '{$badCol}' does not exist in the target table(s).";
            }
        }

        // Error Pattern 3: PostgreSQL unquoted column does not exist
        if ($driverName === 'pgsql' && preg_match('/column\s+([a-zA-Z_][a-zA-Z0-9_\.]*)\s+does not exist/i', $error, $m)) {
            $badCol = $m[1];
            $colOnly = str_contains($badCol, '.') ? substr($badCol, strrpos($badCol, '.') + 1) : $badCol;
            $candidateCols = $this->collectCandidateColumns($masked, $tablesMap);
            $matchedCol = $this->fuzzyMatch($colOnly, $candidateCols);
            if ($matchedCol !== null) {
                $masked = $this->replaceIdentifierToken($masked, $placeholders, $colOnly, $matchedCol, $driverName);
                $changes[] = "Replaced unknown column '{$colOnly}' with '{$matchedCol}'.";
            }
        }

        // Error Pattern 4: Unknown table / relation does not exist
        if (preg_match("/Table '[^.]+\.([^']+)' doesn't exist/i", $error, $m)
            || preg_match("/Table '([^']+)' doesn't exist/i", $error, $m)
            || preg_match('/relation\s+"([^"]+)"\s+does not exist/i', $error, $m)
        ) {
            $badTable = $m[1];
            $tblOnly = str_contains($badTable, '.') ? substr($badTable, strrpos($badTable, '.') + 1) : $badTable;
            $allTables = array_keys($tablesMap);
            $exactCase = $this->findExactCaseInsensitive($tblOnly, $allTables);
            if ($exactCase !== null && $driverName === 'pgsql' && $exactCase !== strtolower($exactCase)) {
                $masked = $this->replaceIdentifierToken($masked, $placeholders, $tblOnly, '"' . $exactCase . '"', $driverName, true);
                $changes[] = "Quoted mixed-case table name as \"{$exactCase}\" for PostgreSQL.";
            } else {
                $matchedTbl = $this->fuzzyMatch($tblOnly, $allTables);
                if ($matchedTbl !== null) {
                    $masked = $this->replaceIdentifierToken($masked, $placeholders, $tblOnly, $matchedTbl, $driverName);
                    $changes[] = "Replaced unknown table '{$tblOnly}' with '{$matchedTbl}'.";
                } else {
                    $warnings[] = "Table '{$badTable}' was not found in the active database/schema.";
                }
            }
        }

        // Error Pattern 5: PostgreSQL GROUP BY missing column
        if (preg_match('/column\s+"([^"]+)"\s+must appear in the GROUP BY clause/i', $error, $m)) {
            $missingCol = $m[1];
            $qCol = $driverName === 'pgsql' ? $this->quoteIfNeeded($missingCol, 'pgsql') : $missingCol;
            if (preg_match('/\bGROUP\s+BY\b\s+([^\r\n;]+?)(?=\bHAVING\b|\bORDER\s+BY\b|\bLIMIT\b|\bOFFSET\b|;|$)/i', $masked, $gm)) {
                $existing = rtrim(trim($gm[1]), ',');
                if (!preg_match('/\b' . preg_quote($missingCol, '/') . '\b/i', $existing)) {
                    $masked = str_replace($gm[0], 'GROUP BY ' . $existing . ', ' . $qCol . ' ', $masked);
                    $changes[] = "Added '{$missingCol}' to GROUP BY clause.";
                }
            } elseif (preg_match('/\b(ORDER\s+BY|LIMIT|OFFSET)\b/i', $masked)) {
                $masked = preg_replace('/\b(ORDER\s+BY|LIMIT|OFFSET)\b/i', 'GROUP BY ' . $qCol . ' $1', $masked, 1) ?? $masked;
                $changes[] = "Inserted GROUP BY {$qCol} before ordering/limit clause.";
            } else {
                $masked = rtrim($masked, "; \t\n\r") . ' GROUP BY ' . $qCol . ';';
                $changes[] = "Added GROUP BY {$qCol}.";
            }
        }

        // Error Pattern 6: Trailing comma / clause ordering near syntax error
        if (preg_match('/syntax error/i', $error)) {
            $before = $masked;
            $masked = $this->fixClauseOrdering($masked, $changes);
            if ($masked === $before && preg_match('/near\s+[\'"]([^\'"]*)[\'"]/i', $error, $nm)) {
                $near = $nm[1];
                if ($near !== '') {
                    $warnings[] = "Check SQL syntax near '{$near}'.";
                }
            }
        }

        $fixedSql = $this->unmask($masked, $placeholders);
        $rTrimmed = rtrim($fixedSql);
        if ($rTrimmed !== '' && !str_ends_with($rTrimmed, ';')) {
            $fixedSql = $rTrimmed . ';';
        }

        $changes = array_values(array_unique($changes));
        $warnings = array_values(array_unique($warnings));
        $changed = trim($fixedSql) !== trim($sql);

        $explanation = $changed
            ? 'Applied ' . count($changes) . ' fix(es): ' . implode(' ', $changes)
            : ($warnings[0] ?? 'Could not automatically rewrite this error; review the SQL syntax and referenced objects.');

        return [
            'sql' => $fixedSql,
            'fixed' => $changed,
            'changes' => $changes,
            'warnings' => $warnings,
            'explanation' => $explanation,
        ];
    }

    /**
     * Replaces string literals, quoted identifiers (when appropriate), comments, and $$ blocks with tokens.
     *
     * @return array{0: string, 1: array<string, string>}
     */
    private function maskLiteralsAndComments(string $sql, string $driverName): array
    {
        $placeholders = [];
        $out = '';
        $len = strlen($sql);
        $i = 0;
        $counter = 0;

        while ($i < $len) {
            $ch = $sql[$i];
            $next = ($i + 1 < $len) ? $sql[$i + 1] : '';

            // Line comment --
            if ($ch === '-' && $next === '-') {
                $end = strpos($sql, "\n", $i);
                $chunk = $end === false ? substr($sql, $i) : substr($sql, $i, $end - $i);
                $tok = "__UDA_TOK_{$counter}__";
                $counter++;
                $placeholders[$tok] = $chunk;
                $out .= $tok;
                $i += strlen($chunk);
                continue;
            }

            // MariaDB # line comment
            if ($driverName !== 'pgsql' && $ch === '#') {
                $end = strpos($sql, "\n", $i);
                $chunk = $end === false ? substr($sql, $i) : substr($sql, $i, $end - $i);
                $tok = "__UDA_TOK_{$counter}__";
                $counter++;
                $placeholders[$tok] = $chunk;
                $out .= $tok;
                $i += strlen($chunk);
                continue;
            }

            // Block comment /* ... */
            if ($ch === '/' && $next === '*') {
                $end = strpos($sql, '*/', $i + 2);
                $chunk = $end === false ? substr($sql, $i) : substr($sql, $i, $end - $i + 2);
                $tok = "__UDA_TOK_{$counter}__";
                $counter++;
                $placeholders[$tok] = $chunk;
                $out .= $tok;
                $i += strlen($chunk);
                continue;
            }

            // PostgreSQL $$ dollar-quoted string
            if ($driverName === 'pgsql' && $ch === '$' && preg_match('/^\$([A-Za-z_][A-Za-z0-9_]*)?\$/', substr($sql, $i), $dm)) {
                $tag = $dm[0];
                $end = strpos($sql, $tag, $i + strlen($tag));
                $chunk = $end === false ? substr($sql, $i) : substr($sql, $i, $end - $i + strlen($tag));
                $tok = "__UDA_TOK_{$counter}__";
                $counter++;
                $placeholders[$tok] = $chunk;
                $out .= $tok;
                $i += strlen($chunk);
                continue;
            }

            // Single-quoted, double-quoted, or backtick-quoted span
            if ($ch === "'" || $ch === '"' || $ch === '`') {
                $quote = $ch;
                $j = $i + 1;
                while ($j < $len) {
                    if ($sql[$j] === '\\' && $quote !== '`') {
                        $j += 2;
                        continue;
                    }
                    if ($sql[$j] === $quote) {
                        if ($j + 1 < $len && $sql[$j + 1] === $quote) {
                            $j += 2;
                            continue;
                        }
                        $j++;
                        break;
                    }
                    $j++;
                }
                $chunk = substr($sql, $i, $j - $i);
                $tok = "__UDA_TOK_{$counter}__";
                $counter++;
                $placeholders[$tok] = $chunk;
                $out .= $tok;
                $i = $j;
                continue;
            }

            $out .= $ch;
            $i++;
        }

        return [$out, $placeholders];
    }

    private function unmask(string $sql, array $placeholders): string
    {
        if (empty($placeholders)) {
            return $sql;
        }
        return strtr($sql, $placeholders);
    }

    private function fixKeywordTypos(string $sql, array &$changes, array $tablesMap = []): string
    {
        $sql = preg_replace_callback('/\b([A-Za-z]+)\b/', function (array $m) use (&$changes): string {
            $word = $m[1];
            $upper = strtoupper($word);
            if (isset(self::KEYWORD_TYPOS[$upper])) {
                $fixed = self::KEYWORD_TYPOS[$upper];
                $changes[] = "Fixed keyword typo '{$word}' → '{$fixed}'.";
                return $fixed;
            }
            return $word;
        }, $sql) ?? $sql;

        // Contextual fuzzy keyword recovery for unseen typos (e.g. SELECT ... FOMM tbl, ... WHRE ...)
        $knownIdents = array_keys($tablesMap);
        foreach ($tablesMap as $cols) {
            $knownIdents = array_merge($knownIdents, $cols);
        }
        $knownLower = array_flip(array_map('strtolower', $knownIdents));

        // Leading statement keyword (SELECT / INSERT / UPDATE / DELETE / CREATE / SHOW / EXPLAIN)
        $sql = preg_replace_callback('/^\s*([A-Za-z]{3,10})\b/', function (array $m) use ($knownLower, &$changes): string {
            $word = $m[1];
            $upper = strtoupper($word);
            if (in_array($upper, self::SQL_KEYWORDS, true) || isset($knownLower[strtolower($word)])) {
                return $m[0];
            }
            $stmtKeywords = ['SELECT', 'INSERT', 'UPDATE', 'DELETE', 'CREATE', 'ALTER', 'DROP', 'SHOW', 'DESCRIBE', 'EXPLAIN'];
            $maxDist = strlen($upper) <= 3 ? 1 : 2;
            $match = null;
            $bestDist = PHP_INT_MAX;
            foreach ($stmtKeywords as $kw) {
                $d = levenshtein($upper, $kw);
                if ($d <= $maxDist && $d < $bestDist) {
                    $bestDist = $d;
                    $match = $kw;
                }
            }
            if ($match !== null) {
                $changes[] = "Fixed statement keyword '{$word}' → '{$match}'.";
                return str_replace($word, $match, $m[0]);
            }
            return $m[0];
        }, $sql) ?? $sql;

        // Clause keyword between expression/identifier and next identifier/token (e.g., SELECT a, b FOM tbl)
        $sql = preg_replace_callback(
            '/(?<=[\w\*\)`"\'])\s+([A-Za-z]{3,9})\s+(?=(__UDA_TOK_\d+__|[A-Za-z_][A-Za-z0-9_]*|\d+)\b)/',
            function (array $m) use ($knownLower, &$changes): string {
                $word = $m[1];
                $nextWord = strtoupper($m[2]);
                $upper = strtoupper($word);
                if (in_array($upper, self::SQL_KEYWORDS, true) || isset($knownLower[strtolower($word)]) || str_starts_with($word, '__UDA_TOK_')) {
                    return $m[0];
                }
                // Don't rewrite an implicit column alias immediately preceding FROM/WHERE/etc.
                if (in_array($nextWord, ['FROM', 'WHERE', 'GROUP', 'ORDER', 'HAVING', 'LIMIT', 'OFFSET', 'JOIN'], true)) {
                    return $m[0];
                }
                $clauseKeywords = ['FROM', 'WHERE', 'GROUP', 'ORDER', 'HAVING', 'LIMIT', 'OFFSET', 'JOIN', 'INNER', 'LEFT', 'RIGHT', 'SET', 'INTO', 'VALUES'];
                $maxDist = strlen($upper) <= 3 ? 1 : 2;
                $best = null;
                $bestDist = PHP_INT_MAX;
                foreach ($clauseKeywords as $kw) {
                    $d = levenshtein($upper, $kw);
                    if ($d <= $maxDist && $d < $bestDist) {
                        $bestDist = $d;
                        $best = $kw;
                    }
                }
                if ($best !== null) {
                    $changes[] = "Fixed clause keyword '{$word}' → '{$best}'.";
                    return ' ' . $best . ' ';
                }
                return $m[0];
            },
            $sql
        ) ?? $sql;

        return $sql;
    }

    private function fixStructuralSyntax(string $sql, array &$changes): string
    {
        // Remove trailing comma immediately before FROM / WHERE / GROUP BY / ORDER BY / HAVING / LIMIT / )
        $updated = preg_replace('/,\s+(FROM|WHERE|GROUP\s+BY|HAVING|ORDER\s+BY|LIMIT|OFFSET)\b/i', ' $1', $sql);
        if ($updated !== null && $updated !== $sql) {
            $changes[] = 'Removed stray trailing comma before SQL clause.';
            $sql = $updated;
        }

        $updated = preg_replace('/,\s*\)/', ')', $sql);
        if ($updated !== null && $updated !== $sql) {
            $changes[] = 'Removed stray trailing comma before closing parenthesis.';
            $sql = $updated;
        }

        // Convert == to =
        $updated = str_replace('==', '=', $sql);
        if ($updated !== $sql) {
            $changes[] = "Replaced '==' with SQL equality operator '='.";
            $sql = $updated;
        }

        // Fix duplicate consecutive keywords like SELECT SELECT or FROM FROM
        $updated = preg_replace('/\b(SELECT|FROM|WHERE|SET|INTO|VALUES)\s+\1\b/i', '$1', $sql);
        if ($updated !== null && $updated !== $sql) {
            $changes[] = 'Removed duplicate SQL keyword.';
            $sql = $updated;
        }

        // Fix stray symbol typos like SELECT $ FROM or SELECT &34 FROM -> SELECT * FROM
        $updated = preg_replace('/\bSELECT\s+[&$^?~%][A-Za-z0-9_$&^?~%]*\s+FROM\b/i', 'SELECT * FROM', $sql);
        if ($updated !== null && $updated !== $sql) {
            $changes[] = "Replaced invalid token in SELECT list with '*'.";
            $sql = $updated;
        }

        return $this->fixClauseOrdering($sql, $changes);
    }

    private function fixClauseOrdering(string $sql, array &$changes): string
    {
        // Fix LIMIT ... ORDER BY ... -> ORDER BY ... LIMIT ...
        if (preg_match('/\b(LIMIT\s+\d+(?:\s*(?:,|OFFSET)\s*\d+)?)\s+(ORDER\s+BY\s+[^;]+?)(?=;|$)/is', $sql, $m)) {
            $reordered = str_replace($m[0], trim($m[2]) . ' ' . trim($m[1]), $sql);
            if ($reordered !== $sql) {
                $changes[] = 'Moved ORDER BY before LIMIT clause.';
                $sql = $reordered;
            }
        }
        return $sql;
    }

    private function translateToPostgres(string $sql, array &$placeholders, array &$changes, array &$warnings): string
    {
        // Convert backtick-quoted identifiers in placeholders to double-quoted
        foreach ($placeholders as $tok => $val) {
            if (strlen($val) >= 2 && $val[0] === '`' && str_ends_with($val, '`')) {
                $inner = str_replace('``', '`', substr($val, 1, -1));
                $placeholders[$tok] = '"' . str_replace('"', '""', $inner) . '"';
                $changes[] = 'Converted MySQL backtick identifiers (`...`) to PostgreSQL double quotes ("...").';
            }
        }

        // SHOW DATABASES -> pg_database query
        if (preg_match('/^\s*SHOW\s+DATABASES\s*;?\s*$/i', $sql)) {
            $changes[] = 'Translated SHOW DATABASES to PostgreSQL pg_database query.';
            return "SELECT datname AS database_name FROM pg_database WHERE datistemplate = false ORDER BY datname;";
        }

        // SHOW TABLES -> pg_tables query
        if (preg_match('/^\s*SHOW\s+TABLES\s*;?\s*$/i', $sql)) {
            $changes[] = 'Translated SHOW TABLES to PostgreSQL pg_tables query.';
            return "SELECT tablename AS table_name FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename;";
        }

        // DESCRIBE tbl / DESC tbl -> information_schema.columns
        if (preg_match('/^\s*(?:DESCRIBE|DESC)\s+([^\s;]+)\s*;?\s*$/i', $sql, $m)) {
            $tblRaw = $this->unmask($m[1], $placeholders);
            $tblClean = trim($tblRaw, "\"'` ");
            $changes[] = "Translated DESCRIBE {$tblClean} to PostgreSQL information_schema query.";
            return sprintf(
                "SELECT column_name, data_type, is_nullable, column_default FROM information_schema.columns WHERE table_schema = 'public' AND table_name = '%s' ORDER BY ordinal_position;",
                str_replace("'", "''", $tblClean)
            );
        }

        // IFNULL( -> COALESCE(
        $updated = preg_replace('/\bIFNULL\s*\(/i', 'COALESCE(', $sql);
        if ($updated !== null && $updated !== $sql) {
            $changes[] = 'Converted IFNULL() to PostgreSQL COALESCE().';
            $sql = $updated;
        }

        // CURDATE() -> CURRENT_DATE, CURTIME() -> CURRENT_TIME
        $updated = preg_replace('/\bCURDATE\s*\(\s*\)/i', 'CURRENT_DATE', $sql);
        if ($updated !== null && $updated !== $sql) {
            $changes[] = 'Converted CURDATE() to CURRENT_DATE.';
            $sql = $updated;
        }
        $updated = preg_replace('/\bCURTIME\s*\(\s*\)/i', 'CURRENT_TIME', $sql);
        if ($updated !== null && $updated !== $sql) {
            $changes[] = 'Converted CURTIME() to CURRENT_TIME.';
            $sql = $updated;
        }

        // LIMIT offset, count -> LIMIT count OFFSET offset
        $updated = preg_replace_callback('/\bLIMIT\s+(\d+)\s*,\s*(\d+)\b/i', static function (array $m): string {
            return 'LIMIT ' . $m[2] . ' OFFSET ' . $m[1];
        }, $sql);
        if ($updated !== null && $updated !== $sql) {
            $changes[] = 'Converted MySQL LIMIT offset, count to PostgreSQL LIMIT count OFFSET offset.';
            $sql = $updated;
        }

        // AUTO_INCREMENT -> GENERATED ALWAYS AS IDENTITY
        $updated = preg_replace('/\bAUTO_INCREMENT\b/i', 'GENERATED ALWAYS AS IDENTITY', $sql);
        if ($updated !== null && $updated !== $sql) {
            $changes[] = 'Converted AUTO_INCREMENT to GENERATED ALWAYS AS IDENTITY.';
            $sql = $updated;
        }

        // Strip MySQL table options like ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        $updated = preg_replace('/\)\s*(?:ENGINE\s*=\s*\w+|DEFAULT\s+CHARSET\s*=\s*\w+|COLLATE\s*=\s*\w+)+/i', ')', $sql);
        if ($updated !== null && $updated !== $sql) {
            $changes[] = 'Removed MySQL-specific ENGINE/CHARSET table options.';
            $sql = $updated;
        }

        if (preg_match('/\bGROUP_CONCAT\s*\(/i', $sql)) {
            $warnings[] = 'PostgreSQL uses STRING_AGG(expr, delimiter) instead of GROUP_CONCAT().';
        }

        return $sql;
    }

    private function translateToMariaDb(string $sql, array &$placeholders, array &$changes, array &$warnings): string
    {
        // Convert double-quoted identifiers in placeholders when they clearly act as identifiers
        foreach ($placeholders as $tok => $val) {
            if (strlen($val) >= 2 && $val[0] === '"' && str_ends_with($val, '"')) {
                $inner = str_replace('""', '"', substr($val, 1, -1));
                // Check if token appears after identifier-context keyword or before .
                $isIdentPos = preg_match('/\b(?:FROM|JOIN|INTO|UPDATE|TABLE|DESCRIBE|DESC|DROP|TRUNCATE|ALTER)\s+' . preg_quote($tok, '/') . '\b/i', $sql)
                    || preg_match('/' . preg_quote($tok, '/') . '\s*\./', $sql)
                    || preg_match('/\.\s*' . preg_quote($tok, '/') . '/', $sql);
                if ($isIdentPos) {
                    $placeholders[$tok] = '`' . str_replace('`', '``', $inner) . '`';
                    $changes[] = 'Converted PostgreSQL double-quoted identifiers ("...") to MariaDB backticks (`...`).';
                }
            }
        }

        // ILIKE -> LIKE
        $updated = preg_replace('/\bILIKE\b/i', 'LIKE', $sql);
        if ($updated !== null && $updated !== $sql) {
            $changes[] = 'Converted PostgreSQL ILIKE to MariaDB LIKE.';
            $sql = $updated;
        }

        // SERIAL PRIMARY KEY -> INT AUTO_INCREMENT PRIMARY KEY
        $updated = preg_replace('/\bBIGSERIAL\s+PRIMARY\s+KEY\b/i', 'BIGINT AUTO_INCREMENT PRIMARY KEY', $sql);
        if ($updated !== null && $updated !== $sql) {
            $changes[] = 'Converted BIGSERIAL PRIMARY KEY to BIGINT AUTO_INCREMENT PRIMARY KEY.';
            $sql = $updated;
        }
        $updated = preg_replace('/\bSERIAL\s+PRIMARY\s+KEY\b/i', 'INT AUTO_INCREMENT PRIMARY KEY', $sql);
        if ($updated !== null && $updated !== $sql) {
            $changes[] = 'Converted SERIAL PRIMARY KEY to INT AUTO_INCREMENT PRIMARY KEY.';
            $sql = $updated;
        }

        // PostgreSQL ::type casts -> MariaDB CAST(... AS ...)
        $updated = preg_replace_callback('/([a-zA-Z0-9_`\.]+|__UDA_TOK_\d+__)::(int|integer|bigint|text|varchar|char|date|datetime|timestamp|decimal|numeric|float|double|boolean|bool)\b/i', static function (array $m): string {
            $typeMap = [
                'int' => 'SIGNED',
                'integer' => 'SIGNED',
                'bigint' => 'SIGNED',
                'text' => 'CHAR',
                'varchar' => 'CHAR',
                'char' => 'CHAR',
                'date' => 'DATE',
                'datetime' => 'DATETIME',
                'timestamp' => 'DATETIME',
                'decimal' => 'DECIMAL',
                'numeric' => 'DECIMAL',
                'float' => 'DECIMAL(18,6)',
                'double' => 'DECIMAL(18,6)',
                'boolean' => 'UNSIGNED',
                'bool' => 'UNSIGNED',
            ];
            $target = $typeMap[strtolower($m[2])] ?? strtoupper($m[2]);
            return 'CAST(' . $m[1] . ' AS ' . $target . ')';
        }, $sql);
        if ($updated !== null && $updated !== $sql) {
            $changes[] = 'Converted PostgreSQL ::type casts to MariaDB CAST(... AS ...).';
            $sql = $updated;
        }

        // CURRENT_SCHEMA() -> DATABASE()
        $updated = preg_replace('/\bCURRENT_SCHEMA\s*\(\s*\)/i', 'DATABASE()', $sql);
        if ($updated !== null && $updated !== $sql) {
            $changes[] = 'Converted CURRENT_SCHEMA() to MariaDB DATABASE().';
            $sql = $updated;
        }

        if (preg_match('/\bSTRING_AGG\s*\(/i', $sql)) {
            $warnings[] = 'MariaDB uses GROUP_CONCAT(expr SEPARATOR delimiter) instead of STRING_AGG().';
        }

        return $sql;
    }

    /**
     * Fuzzy-matches unquoted table and column names against live schema metadata.
     *
     * @param array<string, string[]> $tablesMap
     */
    private function correctSchemaIdentifiers(
        string $sql,
        string $driverName,
        array $tablesMap,
        array &$changes
    ): string {
        $allTables = array_keys($tablesMap);

        // 1. Table names after FROM / JOIN / INTO / UPDATE / DESCRIBE / TRUNCATE
        $sql = preg_replace_callback(
            '/\b(FROM|JOIN|INTO|UPDATE|TRUNCATE\s+TABLE|DESCRIBE)\s+([a-zA-Z_][a-zA-Z0-9_]*)\b/i',
            function (array $m) use ($allTables, &$changes): string {
                $kw = $m[1];
                $tbl = $m[2];
                if (in_array(strtoupper($tbl), self::SQL_KEYWORDS, true)) {
                    return $m[0];
                }
                if ($this->findExactCaseInsensitive($tbl, $allTables) !== null) {
                    return $m[0];
                }
                $match = $this->fuzzyMatch($tbl, $allTables);
                if ($match !== null) {
                    $changes[] = "Corrected table name '{$tbl}' → '{$match}'.";
                    return $kw . ' ' . $match;
                }
                return $m[0];
            },
            $sql
        ) ?? $sql;

        // 2. Column names against referenced tables (only when table is explicitly known)
        $referencedTables = $this->extractReferencedTables($sql, $tablesMap);
        if (empty($referencedTables)) {
            return $sql;
        }
        $candidateCols = [];
        foreach ($referencedTables as $tbl) {
            foreach ($tablesMap[$tbl] ?? [] as $col) {
                $candidateCols[] = $col;
            }
        }
        $candidateCols = array_values(array_unique($candidateCols));
        if (empty($candidateCols)) {
            return $sql;
        }

        // Collect aliases defined with AS <alias> or FROM/JOIN <table> <alias> so we don't rewrite aliases
        $aliases = [];
        if (preg_match_all('/\bAS\s+([a-zA-Z_][a-zA-Z0-9_]*)\b/i', $sql, $am)) {
            foreach ($am[1] as $a) {
                $aliases[] = strtolower($a);
            }
        }
        if (preg_match_all('/\b(?:FROM|JOIN)\s+(?:[a-zA-Z_][a-zA-Z0-9_]*\.)?[a-zA-Z_][a-zA-Z0-9_]*\s+(?:AS\s+)?([a-zA-Z_][a-zA-Z0-9_]*)\b/i', $sql, $tam)) {
            foreach ($tam[1] as $a) {
                if (!in_array(strtoupper($a), self::SQL_KEYWORDS, true)) {
                    $aliases[] = strtolower($a);
                }
            }
        }

        // Replace misspelled column tokens (skipping table names, aliases, keywords, function calls, and table. prefixes)
        $sql = preg_replace_callback('/\b([a-zA-Z_][a-zA-Z0-9_]*)\b(?!\s*[\(\.])/', function (array $m) use ($candidateCols, $allTables, $aliases, &$changes): string {
            $ident = $m[1];
            $upper = strtoupper($ident);
            if (str_starts_with($ident, '__UDA_TOK_')) {
                return $ident;
            }
            if (in_array($upper, self::SQL_KEYWORDS, true)) {
                return $ident;
            }
            if (in_array(strtolower($ident), $aliases, true)) {
                return $ident;
            }
            if ($this->findExactCaseInsensitive($ident, $allTables) !== null) {
                return $ident;
            }
            if ($this->findExactCaseInsensitive($ident, $candidateCols) !== null) {
                return $ident;
            }
            $match = $this->fuzzyMatch($ident, $candidateCols);
            if ($match !== null) {
                $changes[] = "Corrected column name '{$ident}' → '{$match}'.";
                return $match;
            }
            return $ident;
        }, $sql) ?? $sql;

        return $sql;
    }

    private function checkBalance(string $sql, string $driverName, array &$warnings): void
    {
        $depth = 0;
        $inSingle = false;
        $inDouble = false;
        $inBacktick = false;
        $len = strlen($sql);

        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            $prev = $i > 0 ? $sql[$i - 1] : '';
            if ($ch === "'" && !$inDouble && !$inBacktick && $prev !== '\\') {
                $inSingle = !$inSingle;
            } elseif ($ch === '"' && !$inSingle && !$inBacktick && $prev !== '\\') {
                $inDouble = !$inDouble;
            } elseif ($driverName !== 'pgsql' && $ch === '`' && !$inSingle && !$inDouble) {
                $inBacktick = !$inBacktick;
            } elseif (!$inSingle && !$inDouble && !$inBacktick) {
                if ($ch === '(') {
                    $depth++;
                } elseif ($ch === ')') {
                    $depth--;
                }
            }
        }

        if ($inSingle) {
            $warnings[] = 'Unclosed single-quoted string literal detected.';
        }
        if ($inDouble) {
            $warnings[] = 'Unclosed double-quoted literal/identifier detected.';
        }
        if ($inBacktick) {
            $warnings[] = 'Unclosed backtick identifier detected.';
        }
        if ($depth > 0) {
            $warnings[] = "Missing {$depth} closing parenthesis ')'.";
        } elseif ($depth < 0) {
            $warnings[] = 'Extra closing parenthesis \')\' detected.';
        }
    }

    /**
     * @param array<string, string[]> $tables
     * @return array<string, string[]>
     */
    private function normalizeTablesMap(array $tables): array
    {
        $out = [];
        foreach ($tables as $tName => $cols) {
            if (is_string($tName) && is_array($cols)) {
                $out[$tName] = array_values(array_filter(array_map('strval', $cols), static fn ($c) => $c !== ''));
            }
        }
        return $out;
    }

    private function extractReferencedTables(string $sql, array $tablesMap): array
    {
        $allTables = array_keys($tablesMap);
        $found = [];
        if (preg_match_all('/\b(?:FROM|JOIN|INTO|UPDATE|DESCRIBE)\s+(?:[a-zA-Z_][a-zA-Z0-9_]*\.)?([a-zA-Z_][a-zA-Z0-9_]*)\b/i', $sql, $m)) {
            foreach ($m[1] as $raw) {
                $exact = $this->findExactCaseInsensitive($raw, $allTables);
                if ($exact !== null) {
                    $found[] = $exact;
                }
            }
        }
        return array_values(array_unique($found));
    }

    private function collectCandidateColumns(string $sql, array $tablesMap): array
    {
        $refs = $this->extractReferencedTables($sql, $tablesMap);
        if (!empty($refs)) {
            $cols = [];
            foreach ($refs as $t) {
                $cols = array_merge($cols, $tablesMap[$t] ?? []);
            }
            return array_values(array_unique($cols));
        }
        return $this->collectAllColumns($tablesMap);
    }

    private function collectAllColumns(array $tablesMap): array
    {
        $cols = [];
        foreach ($tablesMap as $cList) {
            $cols = array_merge($cols, $cList);
        }
        return array_values(array_unique($cols));
    }

    private function findExactCaseInsensitive(string $needle, array $haystack): ?string
    {
        $lower = strtolower($needle);
        foreach ($haystack as $item) {
            if (strtolower((string) $item) === $lower) {
                return (string) $item;
            }
        }
        return null;
    }

    private function fuzzyMatch(string $needle, array $candidates): ?string
    {
        if (strlen($needle) < 2 || empty($candidates)) {
            return null;
        }
        $needleLower = strtolower($needle);
        $maxDist = strlen($needle) <= 4 ? 1 : 2;
        $best = null;
        $bestDist = PHP_INT_MAX;

        foreach ($candidates as $cand) {
            $candStr = (string) $cand;
            $candLower = strtolower($candStr);
            if ($candLower === $needleLower) {
                return $candStr;
            }
            $dist = levenshtein($needleLower, $candLower);
            if ($dist <= $maxDist && $dist < $bestDist) {
                $bestDist = $dist;
                $best = $candStr;
            }
        }
        return $best;
    }

    private function replaceIdentifierToken(
        string $masked,
        array &$placeholders,
        string $search,
        string $replacement,
        string $driverName,
        bool $rawReplacement = false
    ): string {
        foreach ($placeholders as $tok => $val) {
            $unquoted = trim($val, "\"'`");
            if (strcasecmp($unquoted, $search) === 0 && ($val[0] === '"' || $val[0] === '`')) {
                if ($rawReplacement) {
                    $placeholders[$tok] = $replacement;
                } else {
                    $q = $driverName === 'pgsql' ? '"' : '`';
                    $placeholders[$tok] = $q . $replacement . $q;
                }
            }
        }
        return preg_replace('/\b' . preg_quote($search, '/') . '\b/i', $replacement, $masked) ?? $masked;
    }

    private function quoteIfNeeded(string $ident, string $driverName): string
    {
        return $driverName === 'pgsql'
            ? '"' . str_replace('"', '""', $ident) . '"'
            : '`' . str_replace('`', '``', $ident) . '`';
    }
}
