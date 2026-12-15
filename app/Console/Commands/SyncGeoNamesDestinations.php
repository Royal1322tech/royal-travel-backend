<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SyncGeoNamesDestinations extends Command
{
    protected $signature = 'destinations:sync-geonames';

    protected $description = 'Import GeoNames cities and countries';

    public function handle(): int
    {
        $directory = storage_path('app/geonames');

        $citiesFile = $directory . '/cities500.txt';
        $countriesFile = $directory . '/countryInfo.txt';

        if (!is_readable($citiesFile) ||
            !is_readable($countriesFile)) {
            $this->error('GeoNames files are missing or unreadable.');

            return self::FAILURE;
        }

        $countries = [];

        foreach (file($countriesFile, FILE_IGNORE_NEW_LINES) as $line) {
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            $columns = explode("\t", $line);

            if (count($columns) >= 5) {
                $countries[$columns[0]] = $columns[4];
            }
        }

        $handle = fopen($citiesFile, 'r');

        if ($handle === false) {
            $this->error('Unable to open cities file.');

            return self::FAILURE;
        }

        $batch = [];
        $total = 0;
        $now = now();

        $this->info('Importing GeoNames destinations...');

        try {
            while (($line = fgets($handle)) !== false) {
                $row = explode("\t", rtrim($line, "\r\n"));

                if (count($row) < 19) {
                    continue;
                }

                $countryCode = strtoupper($row[8]);

                if (!isset($countries[$countryCode])) {
                    continue;
                }

                $batch[] = [
                    'geoname_id' => (int) $row[0],
                    'name' => $row[1],
                    'ascii_name' => $row[2],
                    'alternate_names' => $row[3] ?: null,
                    'latitude' => $row[4],
                    'longitude' => $row[5],
                    'country_code' => $countryCode,
                    'country_name' => $countries[$countryCode],
                    'population' => max(0, (int) $row[14]),
                    'timezone' => $row[17] ?: null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                if (count($batch) >= 1000) {
                    $this->saveBatch($batch);

                    $total += count($batch);
                    $batch = [];

                    $this->line("Imported: {$total}");
                }
            }

            if ($batch !== []) {
                $this->saveBatch($batch);
                $total += count($batch);
            }
        } finally {
            fclose($handle);
        }

        $this->info("Import completed: {$total} destinations.");

        return self::SUCCESS;
    }

    private function saveBatch(array $batch): void
    {
        DB::table('rt_destinations')->upsert(
            $batch,
            ['geoname_id'],
            [
                'name',
                'ascii_name',
                'alternate_names',
                'latitude',
                'longitude',
                'country_code',
                'country_name',
                'population',
                'timezone',
                'updated_at',
            ]
        );
    }
}