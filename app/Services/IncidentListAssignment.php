<?php

namespace App\Services;

use App\Models\Term;
use App\Models\TermGroup;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

class IncidentListAssignment
{
    private const COUNTERS = [
        'total' => 0, 'ungrouped' => 0, 'already' => 0, 'conflicts' => 0,
        'obsolete' => 0, 'collisions' => 0, 'inconsistent' => 0, 'eligible' => 0,
        'already_secondary' => 0, 'transferable' => 0,
    ];

    /** @return list<string> */
    public function readCodes(string $path): array
    {
        $file = realpath($path);
        if (! $file || ! is_file($file) || ! is_readable($file) || filesize($file) > 1048576) {
            throw new DomainException('Fichier local illisible ou supérieur à 1 Mio.');
        }
        $input = fopen($file, 'rb');
        try {
            if (fread($input, 3) !== "\xEF\xBB\xBF") {
                rewind($input);
            }
            $header = fgetcsv($input, null, ';', '"', '');
            if (! $header || count($header) !== 1 || ! in_array(trim((string) $header[0]), ['Liste de codes myABI', 'GROUPTYPE', 'code'], true)) {
                throw new DomainException('En-tête attendu sur une colonne : GROUPTYPE, code ou Liste de codes myABI.');
            }
            $codes = [];
            $line = 1;
            while (($row = fgetcsv($input, null, ';', '"', '')) !== false) {
                $line++;
                $code = trim((string) $row[0], " \t");
                if (count($row) !== 1 || ! preg_match('/\A[A-Za-z0-9][A-Za-z0-9_.-]{0,254}\z/', $code) || isset($codes[$code])) {
                    throw new DomainException("Code absent, invalide ou en double à la ligne $line.");
                }
                $codes[$code] = $code;
            }
            if (! feof($input) || ! $codes) {
                throw new DomainException('Liste vide ou lecture incomplète.');
            }

            return array_values($codes);
        } finally {
            fclose($input);
        }
    }

    /** @return array{array, list<int>, array<int, list<int>>} Summary, ungrouped IDs, transfers by original group. */
    public function simulate(int $groupId, array $codes, ?int $secondaryId = null): array
    {
        if ($secondaryId === $groupId) {
            throw new DomainException('Les deux groupes de destination doivent être distincts.');
        }
        if (! DB::transactionLevel() && in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        }

        return DB::transaction(function () use ($groupId, $codes, $secondaryId) {
            $snapshot = now()->toIso8601String();
            $group = $this->destination($groupId);
            $secondary = $secondaryId === null ? null : $this->destination($secondaryId);
            $blocked = DB::table('import_rows')->where('collision', true)->whereNotNull('term_id')
                ->whereIn('import_id', DB::table('import_batches')->select('id')->where('type', 'incident')->where('status', 'applied'))
                ->distinct()->pluck('term_id')->flip()->all();
            $lists = [];
            foreach ($codes as $code) {
                $lists[$code] = ['code' => $code, 'other_groups' => []] + self::COUNTERS;
            }
            $hash = hash_init('sha256');
            $ids = $seen = $conflicts = $transfers = [];
            $terms = Term::where('type', 'incident')->select(['id', 'key', 'context', 'term_group_id', 'obsolete'])
                ->toBase()->lazyById(3000);
            foreach ($terms as $term) {
                $key = json_decode($term->key, flags: JSON_THROW_ON_ERROR);
                $code = is_array($key) ? ($key[0] ?? null) : null;
                if (! is_string($code) || ! isset($lists[$code])) {
                    if (isset($lists[$term->context])) {
                        $lists[$term->context]['inconsistent']++;
                    }

                    continue;
                }
                $identity = json_encode($key, JSON_THROW_ON_ERROR);
                if (isset($seen[$identity])) {
                    throw new DomainException('Identité exacte en double dans le catalogue courant. Vérifier la consolidation.');
                }
                $seen[$identity] = true;
                $list = &$lists[$code];
                $list['total']++;
                $other = $term->term_group_id;
                if ($other === null) {
                    $list['ungrouped']++;
                } elseif ($other === $groupId) {
                    $list['already']++;
                } elseif ($other === $secondaryId) {
                    $list['already_secondary']++;
                } else {
                    $list['conflicts']++;
                    $list['other_groups'][$other] = ($list['other_groups'][$other] ?? 0) + 1;
                    $conflicts[$other] = ($conflicts[$other] ?? 0) + 1;
                }
                $invalid = $term->context !== $code || count($key) !== 4 || ! array_all($key, fn ($part) => is_string($part));
                $list['inconsistent'] += (int) $invalid;
                $list['obsolete'] += (int) $term->obsolete;
                $list['collisions'] += (int) isset($blocked[$term->id]);
                if (! $invalid && ! $term->obsolete && ! isset($blocked[$term->id])) {
                    if ($other === null) {
                        $list['eligible']++;
                        $ids[] = $term->id;
                    } elseif ($secondary !== null && $other !== $groupId && $other !== $secondaryId) {
                        $list['transferable']++;
                        $transfers[$other][] = $term->id;
                    }
                }
                hash_update($hash, json_encode([$term, isset($blocked[$term->id])], JSON_THROW_ON_ERROR)."\n");
                unset($list);
            }
            $totals = [];
            foreach (self::COUNTERS as $field => $_) {
                $totals[$field] = array_sum(array_column($lists, $field));
            }
            $totals['missing'] = count(array_filter($lists, fn ($list) => ! $list['total']));
            $sources = [];
            foreach (TermGroup::whereKey(array_keys($transfers))->orderBy('id')->get() as $source) {
                $sources[$source->id] = $this->groupState($source) + ['transferable' => count($transfers[$source->id])];
            }
            $report = [
                'group' => $group->only('id', 'title'), 'members' => $group->terms()->count(),
                'campaigns' => $this->campaigns($group), 'other_groups' => $conflicts,
                'conflict_group' => $secondary ? $this->groupState($secondary) + ['members' => $secondary->terms()->count()] : null,
                'source_groups' => $sources,
                'totals' => $totals, 'lists' => array_values($lists),
            ];
            hash_update($hash, json_encode($report, JSON_THROW_ON_ERROR));
            $report['fingerprint'] = hash_final($hash);
            $report['snapshot'] = $snapshot;

            return [$report, $ids, $transfers];
        });
    }

    /** A shared operation lock excludes imports throughout the recheck and all batches. */
    public function apply(int $groupId, array $codes, int $managerId, string $fingerprint, callable $progress, ?int $secondaryId = null): array
    {
        return app(OperationLock::class)->run(function () use ($groupId, $codes, $managerId, $fingerprint, $progress, $secondaryId) {
            if (! User::find($managerId)?->canManage()) {
                throw new DomainException('Gestionnaire actif requis.');
            }
            [$report, $ids, $transfers] = $this->simulate($groupId, $codes, $secondaryId);
            if (! hash_equals($report['fingerprint'], $fingerprint)) {
                throw new DomainException('La sélection ou le groupe a changé. Relancer la simulation.');
            }
            if ($report['totals']['missing'] || $report['totals']['inconsistent']) {
                throw new DomainException('Résoudre les listes absentes ou incohérentes avant application.');
            }
            $total = count($ids) + $report['totals']['transferable'];
            $done = 0;
            $primary = $report['group'] + ['campaigns' => $report['campaigns'], 'archived' => false];
            foreach (array_chunk($ids, 500) as $batch) {
                $this->assignBatch($managerId, $batch, $primary, null, $fingerprint);
                $done += count($batch);
                $progress($done, $total);
            }
            foreach ($transfers as $sourceId => $terms) {
                foreach (array_chunk($terms, 500) as $batch) {
                    $this->assignBatch($managerId, $batch, $report['conflict_group'], $report['source_groups'][$sourceId], $fingerprint);
                    $done += count($batch);
                    $progress($done, $total);
                }
            }

            return $report + ['assigned' => $done];
        });
    }

    private function assignBatch(int $managerId, array $batch, array $destination, ?array $source, string $fingerprint): void
    {
        DB::transaction(function () use ($managerId, $batch, $destination, $source, $fingerprint) {
            $manager = User::lockForUpdate()->findOrFail($managerId);
            $expected = array_filter([$destination, $source]);
            $groups = TermGroup::whereKey(array_column($expected, 'id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ($expected as $state) {
                $group = $groups->get($state['id']);
                if (! $group || $group->title !== $state['title'] || ($group->archived_at !== null) !== $state['archived']
                    || $this->campaigns($group) !== $state['campaigns']) {
                    throw new DomainException('Groupe ou campagnes modifiés. Relancer la simulation.');
                }
            }
            $sourceId = $source['id'] ?? null;
            $current = Term::whereIn('id', $batch)->where('type', 'incident')->where('term_group_id', $sourceId)
                ->where('obsolete', false)->orderBy('id')->lockForUpdate()->pluck('id')->all();
            if ($current !== $batch) {
                throw new DomainException('Sélection modifiée pendant le traitement. Relancer la simulation.');
            }
            $target = $groups->get($destination['id']);
            app(GroupService::class)->assignTerms($manager, $target, $batch);
            app(AuditService::class)->record('group.lists_assigned', $target, ['term_group_id' => $sourceId],
                ['term_ids' => $batch, 'fingerprint' => $fingerprint], $manager);
        }, 3);
    }

    private function destination(int $id): TermGroup
    {
        $group = TermGroup::find($id);
        if (! $group || $group->archived_at !== null) {
            throw new DomainException('Groupe introuvable ou archivé.');
        }

        return $group;
    }

    private function groupState(TermGroup $group): array
    {
        return $group->only('id', 'title') + ['archived' => $group->archived_at !== null, 'campaigns' => $this->campaigns($group)];
    }

    private function campaigns(TermGroup $group): array
    {
        return $group->campaigns()->orderBy('translation_campaigns.id')
            ->get(['translation_campaigns.id', 'status', 'language', 'objective'])
            ->map->only(['id', 'status', 'language', 'objective'])->all();
    }
}
