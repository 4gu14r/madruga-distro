<?php

namespace App\Services\ModuleGenerator\Database;

use Illuminate\Support\Facades\File;

class DatabaseGenerator
{
    public function generate(string $modelName): void
    {
        $path = database_path('seeders/DatabaseSeeder.php');

        if (!File::exists($path)) return;

        $content = File::get($path);
        $seederClass = "{$modelName}Seeder::class";

        if (str_contains($content, $seederClass)) {
            return;
        }

        if (str_contains($content, '$this->call([')) {

            $content = preg_replace_callback(
                '/\$this->call\(\[(.*?)\]\);/s',
                function ($matches) use ($seederClass) {

                    $items = array_filter(
                        array_map('trim', explode(',', $matches[1]))
                    );

                    $items[] = $seederClass;

                    $items = array_unique($items);

                    $formatted = implode(",\n            ", $items);

                    return "\$this->call([\n            {$formatted}\n        ]);";
                },
                $content
            );

        } else {

            $content = preg_replace(
                '/public function run\(\): void\s*\{/',
                "public function run(): void\n    {\n        \$this->call([\n            {$seederClass}\n        ]);",
                $content
            );
        }

        File::put($path, $content);
    }
}