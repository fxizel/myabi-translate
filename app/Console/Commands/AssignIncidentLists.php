<?php

namespace App\Console\Commands;

use App\Services\AtomicFileWriter;
use App\Services\IncidentListAssignment;
use App\Services\PrivateStoragePermissions;
use DomainException;
use Illuminate\Console\Command;
use Throwable;

class AssignIncidentLists extends Command
{
    protected $signature = 'referentiel:affecter-listes
        {--fichier= : CSV local avec une colonne GROUPTYPE}
        {--groupe= : Identifiant du groupe de destination}
        {--groupe-conflits= : Destination facultative des termes admissibles classés dans un autre groupe}
        {--simulation : Analyser sans affecter de termes (par défaut)}
        {--appliquer : Exécuter les affectations du bilan examiné}
        {--gestionnaire= : Identifiant du gestionnaire pour l’application}
        {--empreinte= : Empreinte du rapport de simulation examiné}';

    protected $description = 'Simuler ou appliquer le classement de listes de codes d’intervention';

    public function handle(IncidentListAssignment $service, PrivateStoragePermissions $permissions, AtomicFileWriter $writer): int
    {
        $apply = $this->option('appliquer');
        $group = $this->option('groupe');
        $secondary = $this->option('groupe-conflits');
        if ($this->input->hasParameterOption('--groupe-conflits') && (! $this->validId($secondary) || (int) $secondary === (int) $group)) {
            $this->error('Le groupe de conflits doit avoir un identifiant positif distinct du groupe principal.');

            return self::INVALID;
        }
        $secondary = $secondary === null ? null : (int) $secondary;
        $manager = $this->option('gestionnaire');
        $fingerprint = (string) $this->option('empreinte');
        if (! $this->option('fichier') || ! $this->validId($group)
            || ($apply && ($this->option('simulation') || ! $this->validId($manager) || ! preg_match('/\A[a-f0-9]{64}\z/', $fingerprint)))) {
            $this->error('Indiquer --fichier et --groupe. Pour écrire, utiliser --appliquer avec --gestionnaire et --empreinte, sans --simulation.');

            return self::INVALID;
        }
        try {
            $codes = $service->readCodes($this->option('fichier'));
            $directory = storage_path('app/private/reports');
            $permissions->ensureDirectory($directory);
            $name = 'listes-'.now()->format('Ymd-His').'-'.bin2hex(random_bytes(6)).'.json';
            if ($apply) {
                $report = $service->apply((int) $group, $codes, (int) $manager, $fingerprint,
                    fn ($done, $total) => $this->line("Termes affectés : $done / $total"), $secondary);
            } else {
                [$report] = $service->simulate((int) $group, $codes, $secondary);
            }
            $report += ['simulation' => ! $apply, 'assigned' => 0, 'date' => now()->toIso8601String()];
            $writer->write($directory.'/'.$name, json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n");
            $this->info($apply ? 'Application terminée.' : 'Simulation terminée. Aucune affectation.');
            $this->line(json_encode(['lists' => count($codes), 'assigned' => $report['assigned'],
                'campaigns' => count($report['campaigns'])] + $report['totals'], JSON_THROW_ON_ERROR));
            $this->line('Rapport privé : storage/app/private/reports/'.$name);

            return self::SUCCESS;
        } catch (DomainException $e) {
            $this->error($e->getMessage());
        } catch (Throwable $e) {
            // Database exceptions can contain query bindings and private data.
            $this->error('Traitement interrompu ('.class_basename($e).'). Vérifier les droits et la disponibilité du stockage et de la base.');
        }
        if ($apply) {
            $this->warn('Les lots déjà validés sont conservés. Vérifier le journal et relancer une simulation avant de reprendre.');
        }

        return self::FAILURE;
    }

    private function validId(?string $id): bool
    {
        return $id !== null && (string) (int) $id === $id && (int) $id > 0;
    }
}
