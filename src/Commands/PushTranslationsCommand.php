<?php

namespace TranslationsClient\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Str;
use TranslationsClient\Commands\Concerns\CallsTranslationManager;
use TranslationsClient\LangReader;

class PushTranslationsCommand extends Command
{
    use CallsTranslationManager;

    private const NEW_KEYS_SHOWN = 50;

    protected $signature = 'translations:push
                            {--locale= : Only push a specific locale (e.g. en)}
                            {--overwrite : Overwrite existing translations (default from config)}
                            {--dry-run : Show what would be pushed without sending}';

    protected $description = 'Push translations from this project to the Translation Manager';

    public function handle(): int
    {
        $url = config('translations-client.url');
        $token = config('translations-client.token');

        if (! $url || ! $token) {
            $this->error('TRANSLATIONS_URL and TRANSLATIONS_TOKEN must be set in your .env file.');

            return self::FAILURE;
        }

        $langPath = config('translations-client.lang_path') ?? lang_path();
        $excludeFiles = config('translations-client.exclude_files', []);
        $overwrite = $this->option('overwrite') ?? config('translations-client.overwrite', true);
        $dryRun = $this->option('dry-run');

        $reader = new LangReader($langPath);
        $locales = $this->option('locale')
            ? [$this->option('locale')]
            : $reader->discoverLocales();

        if (empty($locales)) {
            $this->warn('No locales found in: '.$langPath);

            return self::SUCCESS;
        }

        $this->info(sprintf(
            '%shing %d locale(s): %s',
            $dryRun ? '[DRY RUN] Would pus' : 'Pus',
            count($locales),
            implode(', ', $locales),
        ));

        $totalNew = 0;
        $totalUpdated = 0;
        $totalKeys = 0;
        $newKeys = [];
        $newKeysTotal = 0;
        $historyUrl = null;
        $failed = [];

        // One id for the whole run, so the Translation Manager shows every locale as a single push.
        $batch = (string) Str::uuid();

        foreach ($locales as $locale) {
            $groups = $reader->readPhpGroups($locale, $excludeFiles);
            $jsonTranslations = $reader->readJsonGroup($locale);

            if ($jsonTranslations) {
                $groups['_json'] = $jsonTranslations;
            }

            if (empty($groups)) {
                $this->line("  <comment>{$locale}</comment>: no files found, skipping.");

                continue;
            }

            $keyCount = array_sum(array_map('count', $groups));

            if ($dryRun) {
                $this->line("  <comment>{$locale}</comment>: {$keyCount} keys across ".count($groups).' groups.');

                continue;
            }

            try {
                $response = $this->translationManager($token)
                    ->post(rtrim($url, '/').'/api/v1/import', [
                        'locale' => $locale,
                        'groups' => $groups,
                        'overwrite' => $overwrite,
                        'batch' => $batch,
                    ]);
            } catch (ConnectionException $exception) {
                $this->error("  {$locale}: failed — {$exception->getMessage()}");
                $failed[] = $locale;

                continue;
            }

            if ($response->failed()) {
                $this->error("  {$locale}: failed — HTTP {$response->status()}: ".$response->body());
                $failed[] = $locale;

                continue;
            }

            $data = $response->json();
            $new = $data['new'] ?? 0;
            $updated = $data['updated'] ?? 0;
            $total = $data['total'] ?? $keyCount;

            $totalNew += $new;
            $totalUpdated += $updated;
            $totalKeys += $total;

            foreach ($data['new_keys'] ?? [] as $newKey) {
                $newKeys[$newKey] = true;
            }

            $newKeysTotal = max($newKeysTotal, (int) ($data['new_keys_total'] ?? 0), count($newKeys));
            $historyUrl = $data['history_url'] ?? $historyUrl;

            $this->line("  <info>{$locale}</info>: {$total} keys — {$new} new, {$updated} updated.");
        }

        if (! $dryRun) {
            $this->newLine();
            $this->info("Done. Total: {$totalKeys} keys — {$totalNew} new, {$totalUpdated} updated.");

            $this->reportNewKeys(array_keys($newKeys), $newKeysTotal);

            if ($historyUrl) {
                $this->newLine();
                $this->line("See everything this push changed: <comment>{$historyUrl}</comment>");
            }
        }

        if ($failed !== []) {
            $this->newLine();
            $this->error('Failed locale(s): '.implode(', ', $failed).'. Run the push again with --locale to retry them.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * List the keys the server did not know before this push.
     *
     * @param  list<string>  $newKeys
     */
    private function reportNewKeys(array $newKeys, int $total): void
    {
        if ($newKeys === []) {
            return;
        }

        $shown = array_slice($newKeys, 0, self::NEW_KEYS_SHOWN);

        $this->newLine();
        $this->line('<info>New keys:</info>');

        foreach ($shown as $newKey) {
            $this->line("  + {$newKey}");
        }

        $hidden = max($total, count($newKeys)) - count($shown);

        if ($hidden > 0) {
            $this->line("  … and {$hidden} more");
        }
    }
}
