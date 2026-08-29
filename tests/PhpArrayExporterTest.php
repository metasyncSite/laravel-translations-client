<?php

namespace TranslationsClient\Tests;

use PHPUnit\Framework\TestCase;
use TranslationsClient\PhpArrayExporter;

/**
 * The exporter emits PHP source that the application loads on every request, so the
 * only assertion that really counts is a round trip: write the file, read it back,
 * and get exactly the translations that went in.
 */
class PhpArrayExporterTest extends TestCase
{
    private PhpArrayExporter $exporter;

    protected function setUp(): void
    {
        $this->exporter = new PhpArrayExporter;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function roundTrip(array $data): array
    {
        $file = tempnam(sys_get_temp_dir(), 'lang').'.php';
        file_put_contents($file, "<?php\n\nreturn ".$this->exporter->export($data).";\n");

        try {
            return require $file;
        } finally {
            @unlink($file);
        }
    }

    public function test_it_keeps_double_quotes_untouched(): void
    {
        // addslashes() used to add a backslash here that the parser never consumed,
        // so the markup reached the page as class=\"btn\".
        $data = ['cta' => 'Натисніть <a class="btn" href="/x">тут</a>'];

        $this->assertSame($data, $this->roundTrip($data));
        $this->assertStringNotContainsString('\\"', $this->exporter->export($data));
    }

    public function test_it_escapes_single_quotes_in_values(): void
    {
        $data = ['greeting' => "It's here"];

        $this->assertSame($data, $this->roundTrip($data));
    }

    public function test_it_escapes_backslashes_in_values(): void
    {
        $data = ['path' => 'C:\\temp\\file', 'regex' => '\\d+'];

        $this->assertSame($data, $this->roundTrip($data));
    }

    public function test_it_escapes_quotes_in_keys(): void
    {
        // An unescaped key produced a file with a syntax error, which fatals the
        // whole application rather than losing a single string.
        $data = ["it's" => 'value'];

        $this->assertSame($data, $this->roundTrip($data));
    }

    public function test_it_exports_nested_groups(): void
    {
        $data = ['auth' => ['login' => 'Увійти', 'failed' => "Він'є"]];

        $this->assertSame($data, $this->roundTrip($data));
    }

    public function test_it_keeps_non_string_scalars_as_themselves(): void
    {
        $data = ['enabled' => true, 'count' => 3, 'ratio' => 1.5, 'missing' => null];

        $this->assertSame($data, $this->roundTrip($data));
    }

    public function test_it_preserves_multibyte_text(): void
    {
        $data = ['service' => 'Лазерная эпиляция бедер', 'emoji' => '🚀'];

        $this->assertSame($data, $this->roundTrip($data));
    }

    public function test_it_exports_list_keys_without_quotes(): void
    {
        $data = ['items' => ['first', 'second']];

        $this->assertSame($data, $this->roundTrip($data));
        $this->assertStringContainsString('0 => ', $this->exporter->export($data));
    }
}
