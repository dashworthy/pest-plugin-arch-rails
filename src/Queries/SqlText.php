<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginArchRails\Queries;

final class SqlText
{
    private const int MIN_WEAK_KEYWORDS = 2;

    /** @var list<string> */
    private const array SQL_ONLY_CLAUSES = [
        '/\bSELECT\b/',
        '/\b(?:GROUP|ORDER|PARTITION)\s+BY\b/',
        '/\bCASE\s+(?:[\w.`]+\s+)?WHEN\b/',
        '/\b(?:LEFT|RIGHT|INNER|OUTER|CROSS)\s+JOIN\b/',
        '/\bIS\s+(?:NOT\s+)?NULL\b/',
        '/\bINSERT\s+INTO\b/',
        '/\bDELETE\s+FROM\b/',
        '/\bUPDATE\s+\S+\s+SET\b/',
        '/\bUNION(?:\s+ALL)?\s+SELECT\b/',
        '/\b(?:AVG|CAST|CEIL|COALESCE|CONCAT|CONCAT_WS|COUNT|DATEDIFF|DATE_FORMAT|FLOOR|GROUP_CONCAT|IF|IFNULL|JSON_ARRAYAGG|JSON_EXTRACT|JSON_OBJECT|LAG|LEAD|LPAD|MAX|MIN|NULLIF|ROUND|ROW_NUMBER|RPAD|SUBSTRING|SUM|TIMESTAMPDIFF)\(/',
    ];

    /** @var list<string> */
    private const array WEAK_KEYWORDS = [
        '/\bAND\b/',
        '/\bAS\b/',
        '/\bASC\b/',
        '/\bBETWEEN\b/',
        '/\bDESC\b/',
        '/\bDISTINCT\b/',
        '/\bELSE\b/',
        '/\bEND\b/',
        '/\bEXISTS\b/',
        '/\bFROM\b/',
        '/\bHAVING\b/',
        '/\bIN\s*\(/',
        '/\bJOIN\b/',
        '/\bLIKE\b/',
        '/\bLIMIT\b/',
        '/\bNOT\b/',
        '/\bNULL\b/',
        '/\bON\b/',
        '/\bOR\b/',
        '/\bOVER\s*\(/',
        '/\bSEPARATOR\b/',
        '/\bTHEN\b/',
        '/\bWHERE\b/',
    ];

    public static function contains(string $text): bool
    {
        if (array_any(self::SQL_ONLY_CLAUSES, fn (string $clause): bool => preg_match($clause, $text) === 1)) {
            return true;
        }

        return count(array_filter(self::WEAK_KEYWORDS, fn (string $keyword): bool => preg_match($keyword, $text) === 1)) >= self::MIN_WEAK_KEYWORDS;
    }
}
