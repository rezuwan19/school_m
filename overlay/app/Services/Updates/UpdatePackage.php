<?php

declare(strict_types=1);

namespace App\Services\Updates;

final class UpdatePackage
{
    /**
     * @param  list<string>  $composerRequires
     * @param  array<string, string>  $files  পথ => sha256
     */
    public function __construct(
        public string $name,
        public string $version,
        public ?string $minVersion,
        public string $description,
        public array $composerRequires,
        public array $files,
    ) {
    }
}
