<?php

namespace App\Console\Commands;

use App\Models\Location;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportLocations extends Command
{
    protected $signature = 'locations:import
        {cities-file : Path to a GeoNames cities dump, e.g. cities15000.txt}
        {country-file : Path to GeoNames countryInfo.txt}';

    protected $description = 'Import cities from a GeoNames dump into the locations table.';

    public function handle(): int
    {
        $citiesPath = $this->argument('cities-file');
        $countryPath = $this->argument('country-file');

        if (! is_file($citiesPath) || ! is_file($countryPath)) {
            $this->error('One or both input files do not exist.');

            return self::FAILURE;
        }

        $countries = $this->loadCountries($countryPath);

        $handle = fopen($citiesPath, 'r');

        $seen = [];
        $batch = [];
        $imported = 0;
        $now = now();

        while (($line = fgets($handle)) !== false) {
            $fields = explode("\t", rtrim($line, "\n"));

            if (count($fields) < 15) {
                continue;
            }

            [$geonameId, $name, $asciiName, , $latitude, $longitude, , , $countryCode, , $admin1, , , , $population] = $fields;

            $countryCode = strtoupper($countryCode);
            $cityName = $asciiName !== '' ? $asciiName : $name;

            if (isset($seen[$geonameId])) {
                continue;
            }

            $seen[$geonameId] = true;

            $batch[] = [
                'name' => $cityName,
                'country' => $countries[$countryCode] ?? $countryCode,
                'country_code' => $countryCode,
                'admin_area' => $admin1 !== '' ? $admin1 : null,
                'latitude' => $latitude !== '' ? $latitude : null,
                'longitude' => $longitude !== '' ? $longitude : null,
                'population' => $population !== '' ? (int) $population : null,
                'provider' => 'geonames',
                'external_id' => $geonameId,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $imported++;

            if (count($batch) >= 1000) {
                $this->upsertBatch($batch);
                $batch = [];
                $this->output->write('.');
            }
        }

        if ($batch) {
            $this->upsertBatch($batch);
        }

        fclose($handle);

        $this->newLine();
        $this->info("Imported {$imported} locations.");

        $this->reconcileTestLocations();

        return self::SUCCESS;
    }

    protected function upsertBatch(array $rows): void
    {
        DB::table('locations')->upsert(
            $rows,
            ['provider', 'external_id'],
            ['name', 'country', 'country_code', 'admin_area', 'latitude', 'longitude', 'population', 'updated_at']
        );
    }

    /**
     * Any manually-created test locations (provider = "test") that now have
     * a matching real GeoNames row should be pointed at by existing
     * influencer_locations rows instead, then removed.
     */
    protected function reconcileTestLocations(): void
    {
        $testLocations = Location::where('provider', 'test')->get();

        $reconciled = 0;

        foreach ($testLocations as $testLocation) {
            $replacement = Location::where('provider', 'geonames')
                ->where('name', $testLocation->name)
                ->where('country_code', $testLocation->country_code)
                ->first();

            if (! $replacement) {
                continue;
            }

            DB::table('influencer_locations')
                ->where('location_id', $testLocation->id)
                ->update(['location_id' => $replacement->id]);

            $testLocation->delete();

            $reconciled++;
        }

        if ($reconciled > 0) {
            $this->info("Reconciled {$reconciled} test location(s) with real GeoNames data.");
        }
    }

    protected function loadCountries(string $path): array
    {
        $countries = [];

        $handle = fopen($path, 'r');

        while (($line = fgets($handle)) !== false) {
            if ($line === '' || $line[0] === '#') {
                continue;
            }

            $fields = explode("\t", rtrim($line, "\n"));

            if (count($fields) < 5) {
                continue;
            }

            $countries[strtoupper($fields[0])] = $fields[4];
        }

        fclose($handle);

        return $countries;
    }
}
