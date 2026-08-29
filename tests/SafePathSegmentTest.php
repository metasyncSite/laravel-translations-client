<?php

namespace TranslationsClient\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use TranslationsClient\SafePathSegment;

class SafePathSegmentTest extends TestCase
{
    /**
     * @return array<string, array{0: string}>
     */
    public static function unsafeSegments(): array
    {
        return [
            'empty' => [''],
            'current directory' => ['.'],
            'parent directory' => ['..'],
            'traversal' => ['../../config/app'],
            'forward slash' => ['nested/group'],
            'backslash' => ['nested\\group'],
            'null byte' => ["group\0.php"],
        ];
    }

    #[DataProvider('unsafeSegments')]
    public function test_it_refuses_a_segment_that_could_escape_the_directory(string $segment): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('is not a safe path segment');

        SafePathSegment::guard($segment, 'group name');
    }

    public function test_it_names_what_the_segment_was(): void
    {
        $this->expectExceptionMessage('locale ".." is not a safe path segment');

        SafePathSegment::guard('..', 'locale');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function safeSegments(): array
    {
        return [
            'group' => ['site'],
            'locale' => ['uk'],
            'regional locale' => ['uk-UA'],
            'underscored' => ['_json'],
            'dotted' => ['auth.extra'],
        ];
    }

    #[DataProvider('safeSegments')]
    public function test_it_returns_an_ordinary_segment_unchanged(string $segment): void
    {
        $this->assertSame($segment, SafePathSegment::guard($segment, 'group name'));
    }
}
