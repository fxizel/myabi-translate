<?php

namespace App\Services;

use App\Domain\Devconf\FormatRegistry;
use App\Domain\Devconf\RawExporter;
use App\Models\MyabiVersion;
use App\Models\TermGroup;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class SimpleExportService
{
    public function __construct(
        private DevconfExportService $exports,
        private StorageBudget $budget,
        private AuditService $audit,
        private OperationLock $lock,
    ) {}

    /**
     * Build a complete private CSV before sending any bytes to the client.
     *
     * @param list<int> $groupIds
     */
    public function prepare(User $user, int $versionId, string $type, array $groupIds = []): array
    {
        abort_unless($user->canManage() && $user->isLoginAllowed(), 403);

        sort($groupIds, SORT_NUMERIC);

        return $this->lock->run(function () use ($user, $versionId, $type, $groupIds) {
            $path = null;
            try {
                return DB::transaction(function () use ($user, $versionId, $type, $groupIds, &$path) {
                    $version = MyabiVersion::findOrFail($versionId);
                    $this->exports->assertCurrentVersion($version);
                    if ($groupIds !== [] && TermGroup::visibleTo($user)->whereKey($groupIds)->count() !== count($groupIds)) {
                        throw ValidationException::withMessages(['group_ids' => __('ui.export_groups_invalid')]);
                    }
                    $format = FormatRegistry::get($type);
                    $plan = $this->exports->plan($type, groupIds: $groupIds);
                    $permissions = new PrivateStoragePermissions;
                    $directory = storage_path('app/private/exports');
                    $permissions->ensureDirectory($directory);
                    $this->removeAbandonedFiles($directory);
                    $this->budget->ensure($plan['source_bytes'] * 3 + $plan['records'] * 500 + 10 * 1024 * 1024);
                    $path = $directory.'/'.bin2hex(random_bytes(16)).'.csv';
                    register_shutdown_function(static function () use ($path) {
                        if (is_file($path)) {
                            @unlink($path);
                        }
                    });
                    $coverage = [];
                    $count = 0;
                    $records = $this->exports->records($plan, null, $coverage, $count);
                    $result = (new RawExporter)->exportRecords($plan['header'], $records, $path, $format);
                    $permissions->secureFile($path);
                    if ($result['records'] !== $plan['records']) {
                        throw ValidationException::withMessages(['source' => __('ui.publication_source_count')]);
                    }
                    $this->audit->record('export.downloaded', $version, [], [
                        'version_id' => $versionId, 'type' => $type,
                        ...($groupIds === [] ? [] : ['group_ids' => $groupIds]),
                        'sources' => $this->exports->sourceManifest($plan),
                        'sha256' => $result['sha256'], 'records' => $result['records'],
                        'format_version' => $result['format_version'], 'coverage' => $coverage,
                    ], $user);

                    return ['path' => $path, 'filename' => $format->filename];
                });
            } catch (Throwable $error) {
                if ($path !== null && is_file($path)) {
                    unlink($path);
                }
                throw $error;
            }
        }, true);
    }

    private function removeAbandonedFiles(string $directory): void
    {
        // A killed worker cannot run its finally/shutdown handler. Leave recent
        // files alone because an earlier request may still be sending its CSV.
        $cutoff = now()->subDay()->timestamp;
        foreach (new \DirectoryIterator($directory) as $file) {
            if (! $file->isLink() && $file->isFile() && preg_match('/^[0-9a-f]{32}\.csv$/D', $file->getFilename())
                && $file->getMTime() < $cutoff) {
                unlink($file->getPathname());
            }
        }
    }
}
