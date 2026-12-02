<?php

namespace App\Services\CatalogueSearch;

use App\Domain\Devconf\FormatRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

class PrefixSearch
{
    public function hasUnpreparedReferences(Builder $query): bool
    {
        $reference = $query->getConnection()->getDriverName() === 'mariadb' ? 'catalogue_prefix_reference' : 'catalogue_primary_reference';

        return (clone $query)->whereNull('terms.'.$reference)->exists();
    }

    public function apply(Builder $query, string $prefix, string $language): void
    {
        $connection = $query->getConnection();
        $pattern = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $prefix).'%';
        if ($connection->getDriverName() === 'mariadb') {
            $this->applyIndexed($query, $pattern, $language);

            return;
        }

        $sqlite = $connection->getDriverName() === 'sqlite';
        if ($sqlite) {
            $connection->getPdo()->sqliteCreateFunction('catalogue_prefix_lower', fn (?string $text) => $text === null ? null : mb_strtolower($text), 1, \PDO::SQLITE_DETERMINISTIC);
        }

        $paths = [];
        foreach (FormatRegistry::all() as $type => $format) {
            $paths[$type] = '$.'.json_encode($format->attributeNames[0], JSON_THROW_ON_ERROR).'.'.json_encode($language, JSON_THROW_ON_ERROR);
        }
        $path = 'CASE terms.type '.str_repeat('WHEN ? THEN ? ', count($paths)).'END';
        $pathBindings = [];
        foreach ($paths as $type => $value) {
            array_push($pathBindings, $type, $value);
        }
        $current = $sqlite ? "JSON_EXTRACT(terms.validated, $path)" : "JSON_VALUE(terms.validated, $path)";
        // Keep punctuation and accents literal on installations without the binary prefix indexes.
        $like = fn (string $column) => $sqlite
            ? "catalogue_prefix_lower($column) LIKE catalogue_prefix_lower(?) ESCAPE '!'"
            : "CAST(LOWER($column) AS BINARY) LIKE CAST(LOWER(?) AS BINARY) ESCAPE '!'";
        $query->where(fn (Builder $fields) => $fields
            ->whereRaw($like('terms.label'), [$pattern])
            ->orWhereRaw($like('terms.catalogue_primary_reference'), [$pattern])
            ->orWhereRaw($like($current), [...$pathBindings, $pattern]));
    }

    private function applyIndexed(Builder $query, string $pattern, string $language): void
    {
        $pattern = $query->getConnection()->scalar('SELECT LOWER(?)', [$pattern]);
        $query->where(fn (Builder $fields) => $fields
            ->whereRaw("terms.catalogue_prefix_key LIKE ? ESCAPE '!'", [$pattern])
            ->orWhereRaw("terms.catalogue_prefix_reference LIKE ? ESCAPE '!'", [$pattern])
            ->orWhereRaw("terms.catalogue_prefix_$language LIKE ? ESCAPE '!'", [$pattern]));
    }

    public function highlight(string $value, string $prefix, Profile $profile): string|HtmlString
    {
        $length = mb_strlen($prefix);
        if ($length > 0 && mb_strtolower(mb_substr($value, 0, $length)) === mb_strtolower($prefix)) {
            return $profile->highlight($value, [[0, $length]]);
        }

        return $value;
    }
}
