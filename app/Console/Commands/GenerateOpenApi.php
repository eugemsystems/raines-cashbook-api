<?php

namespace App\Console\Commands;

use App\Services\Docs\OpenApiGenerator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class GenerateOpenApi extends Command
{
    protected $signature = 'docs:openapi {--check : Fail if resources/openapi/saas.yaml is out of date} {--merged= : Write the full merged spec (hand-written + generated) to this path instead}';

    protected $description = 'Regenerate the SaaS OpenAPI paths from the route table';

    public function handle(OpenApiGenerator $generator): int
    {
        if (is_string($this->option('merged')) && $this->option('merged') !== '') {
            File::put((string) $this->option('merged'), $generator->merged());
            $this->info('Wrote the merged spec to '.$this->option('merged').'.');

            return self::SUCCESS;
        }

        $path = resource_path(OpenApiGenerator::FILE);
        $yaml = $generator->render();

        if ($this->option('check')) {
            if (! File::exists($path) || File::get($path) !== $yaml) {
                $this->error('resources/openapi/saas.yaml is out of date. Run: php artisan docs:openapi');

                return self::FAILURE;
            }

            $this->info('OpenAPI is up to date.');

            return self::SUCCESS;
        }

        File::put($path, $yaml);
        $this->info('Wrote '.OpenApiGenerator::FILE.' ('.substr_count($yaml, 'operationId:').' operations).');

        return self::SUCCESS;
    }
}
