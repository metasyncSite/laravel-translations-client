<?php

namespace TranslationsClient\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use RuntimeException;
use TranslationsClient\Commands\Concerns\CallsTranslationManager;
use TranslationsClient\PhpArrayExporter;
use TranslationsClient\SafePathSegment;

class PullTranslationsCommand extends Command
{
    use CallsTranslationManager;

    protected $signature = 'translations:pull
                            {--locale= : Only pull a specific locale (e.g. en)}
                            {--format=php : Output format: php or json}
                            {--dry-run : Show what would be written without touching files}';

    protected $description = 'Pull translations from the Translation Manager into this project\'s lang directory';

    public function handle(): int
    {
        $url = config('translations-client.url');
        $token = config('translations-client.token');

        if (! $url || ! $token) {
            $this->error('TRANSLATIONS_URL and TRANSLATIONS_TOKEN must be set in your .env file.');

            return self::FAILURE;
        }

        $langPath = config('translations-client.lang_path') ?? lang_path();
        $format = $this->option('format');
        $dryRun = $this->option('dry-run');
        $base = rtrim($url, '/');

        try {
            $langData = $this->translationManager($token)->get("{$base}/api/v1/languages");
        } catch (ConnectionException $exception) {
            $this->error('Failed to fetch languages: '.$exception->getMessage());

            return self::FAILURE;
        }

        if ($langData->failed()) {
            $this->error('Failed to fetch languages: '.$langData->body());

            return self::FAILURE;
        }

        $locales = collect($langData->json('data'))->pluck('code')->all();

        if ($onlyLocale = $this->option('locale')) {
            $locales = array_filter($locales, fn ($c) => $c === $onlyLocale);

            if (empty($locales)) {
                $this->error("Locale \"{$onlyLocale}\" not found in Translation Manager.");

                return self::FAILURE;
            }
        }

        $prefix = $dryRun ? '[DRY RUN] ' : '';
        $this->info("{$prefix}Pulling ".count($locales).' locale(s): '.implode(', ', $locales));

        $failed = [];

        foreach ($locales as $locale) {
            try {
                $response = $this->translationManager($token)
                    ->get("{$base}/api/v1/translations/{$locale}?format=nested");
            } catch (ConnectionException $exception) {
                $this->error("  {$locale}: failed — {$exception->getMessage()}");
                $failed[] = $locale;

                continue;
            }

            if ($response->failed()) {
                $this->error("  {$locale}: failed — ".$response->body());
                $failed[] = $locale;

                continue;
            }

            $groups = $response->json('data');

            if (! is_array($groups)) {
                $this->error("  {$locale}: unexpected response, expected a data object.");
                $failed[] = $locale;

                continue;
            }

            $keyCount = array_sum(array_map(
                fn ($group) => is_array($group) ? count($group) : 1,
                $groups
            ));

            if ($dryRun) {
                $this->line("  <comment>{$locale}</comment>: {$keyCount} keys across ".count($groups).' group(s).');

                continue;
            }

            try {
                $written = $this->writeLocale($langPath, $locale, $groups, $format);
            } catch (RuntimeException $exception) {
                $this->error("  {$locale}: {$exception->getMessage()}");
                $failed[] = $locale;

                continue;
            }

            $this->line("  <info>{$locale}</info>: {$keyCount} keys → {$written} file(s) written.");
        }

        if ($failed !== []) {
            $this->newLine();
            $this->error('Failed locale(s): '.implode(', ', $failed).'. Nothing was written for them.');

            return self::FAILURE;
        }

        if (! $dryRun) {
            $this->newLine();
            $this->info('Done.');
        }

        return self::SUCCESS;
    }

    private function writeLocale(string $langPath, string $locale, array $groups, string $format): int
    {
        $written = 0;
        $exporter = new PhpArrayExporter;
        $safeLocale = SafePathSegment::guard($locale, 'locale');

        foreach ($groups as $groupName => $flatKeys) {
            $nested = $this->unflatten((array) $flatKeys);

            if ($groupName === '_json') {
                $this->putFile(
                    "{$langPath}/{$safeLocale}.json",
                    json_encode($nested, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n"
                );
            } else {
                $safeGroup = SafePathSegment::guard((string) $groupName, 'group name');
                $extension = $format === 'json' ? 'json' : 'php';

                $this->putFile(
                    "{$langPath}/{$safeLocale}/{$safeGroup}.{$extension}",
                    $extension === 'json'
                        ? json_encode($nested, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n"
                        : "<?php\n\nreturn ".$exporter->export($nested).";\n"
                );
            }

            $written++;
        }

        return $written;
    }

    /**
     * Restore dot-notation flat keys back to a nested array.
     * ['auth.login' => 'Login'] → ['auth' => ['login' => 'Login']]
     */
    private function unflatten(array $flat): array
    {
        $result = [];

        foreach ($flat as $dotKey => $value) {
            $parts = explode('.', (string) $dotKey);
            $cursor = &$result;

            foreach (array_slice($parts, 0, -1) as $part) {
                if (! isset($cursor[$part]) || ! is_array($cursor[$part])) {
                    $cursor[$part] = [];
                }
                $cursor = &$cursor[$part];
            }

            $cursor[end($parts)] = $value;
        }

        return $result;
    }

    /**
     * Write through a temporary file and rename it into place.
     *
     * A lang file is PHP source that every request loads. A direct write that is cut
     * short — killed process, full disk — leaves a half-written file behind, and the
     * application then fatals on a parse error until someone notices. rename() on the
     * same filesystem is atomic, so a reader sees either the old file or the new one.
     */
    private function putFile(string $path, string $contents): void
    {
        $this->ensureDir(dirname($path));

        $temporary = $path.'.'.getmypid().'.tmp';

        if (file_put_contents($temporary, $contents) === false) {
            @unlink($temporary);

            throw new RuntimeException("could not write {$temporary}");
        }

        if (! rename($temporary, $path)) {
            @unlink($temporary);

            throw new RuntimeException("could not move {$temporary} into {$path}");
        }
    }

    private function ensureDir(string $dir): void
    {
        if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new RuntimeException("could not create directory {$dir}");
        }
    }
}
