<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Str;

use App\Services\ModuleGenerator\Support\FieldParserService;

// Database Layer
use App\Services\ModuleGenerator\Database\MigrationGenerator;
use App\Services\ModuleGenerator\Database\ModelGenerator;
use App\Services\ModuleGenerator\Database\FactoryGenerator;
use App\Services\ModuleGenerator\Database\SeederGenerator;
use App\Services\ModuleGenerator\Database\DatabaseGenerator;

// Business Layer
use App\Services\ModuleGenerator\Business\PolicyGenerator;
use App\Services\ModuleGenerator\Business\TestGenerator;
use App\Services\ModuleGenerator\Business\RequestGenerator;
use App\Services\ModuleGenerator\Business\ControllerGenerator;

// Frontend Layer
use App\Services\ModuleGenerator\Frontend\IndexViewGenerator;
use App\Services\ModuleGenerator\Frontend\FormViewGenerator;
use App\Services\ModuleGenerator\Frontend\WidgetGenerator;

// Support
use App\Services\ModuleGenerator\Support\RouteGenerator;
use App\Services\ModuleGenerator\Support\NavigationGenerator;
use App\Services\ModuleGenerator\Support\TranslationGenerator;
use App\Services\ModuleGenerator\Support\SchemaGenerator;
use App\Services\ModuleGenerator\Support\EnumGenerator;
use App\Services\ModuleGenerator\Support\LookupRegistrar;

class CreateModule extends Command
{
    protected $signature = 'make:module {name?} {--fields=} {--lookup : Generate a lightweight lookup/auxiliary table (Model, migration, factory) with no CRUD pages, meant to be selected from another module\'s form via SelectCreatable}';
    protected $description = 'Create a complete module with CRUD, validation, factory, seeder, dynamic search, and automated tests';

    public function handle(): int
    {
        if (!$this->argument('name')) {
            $this->newLine();
            $this->error(' [ERROR] Missing module name ');
            $this->newLine();
            
            $this->info('To create a module, you must provide its name as the first argument.');
            $this->comment('Correct syntax:');
            $this->line('  php artisan make:module <ModuleName> --fields="field:type"');
            $this->newLine();
            $this->line('  <info>Example:</info>');
            $this->line('  php artisan make:module <comment>Module</comment> --fields="name:string,status:boolean"');
            $this->newLine();

            return 1;
        }

        $name = Str::studly($this->argument('name'));
        $modelName = Str::singular($name);

        $this->info("Starting module creation for: {$modelName}");

        $fields = (new FieldParserService())->parse($this->option('fields'), $modelName);

        if (empty($fields)) {
            $this->error("No valid fields found. Usage: --fields='name:string,status:boolean'");
            return 1;
        }

        try {
            if ($this->option('lookup')) {
                $this->generateLookupLayer($modelName, $fields);

                $this->comment("Finalizing integration...");
                $this->info("Lookup module [{$modelName}] created successfully!");
                $this->line("  It has no CRUD pages. Use it as a foreign key in another module and reference it as: --fields=\"{$this->foreignFieldHint($modelName)}\"");
                return 0;
            }

            $this->generateDatabaseLayer($modelName, $fields);
            $this->generateBusinessLayer($modelName, $fields);
            $this->generateFrontendLayer($modelName, $fields);

            $this->comment("Finalizing integration...");

            $this->info("Module [{$modelName}] created successfully!");
            return 0;
        } catch (\Exception $e) {
            $this->error("Failed to create module: " . $e->getMessage());
            $this->line($e->getTraceAsString());
            return 1;
        }
    }

    /**
     * Lean path used by --lookup: only the database layer (Model, migration,
     * factory, seeder) is generated. No Controller, Policy, Requests, Tests,
     * Schema, Views, web route or navigation entry — this table only exists
     * to be selected from another module's form.
     */
    protected function generateLookupLayer(string $modelName, array $fields): void
    {
        $this->generateDatabaseLayer($modelName, $fields);

        $registrar = new LookupRegistrar();
        $registrar->register($modelName, $fields);
        $registrar->ensureInfrastructure();
    }

    protected function foreignFieldHint(string $modelName): string
    {
        $singular = Str::snake(Str::singular($modelName));

        return "{$singular}_id:integer:{$singular}";
    }

    protected function generateDatabaseLayer(string $modelName, array $fields): void
    {

        $this->call('make:model', [
            'name' => $modelName,
            '-m' => true,
            '-f' => true,
            '-s' => true
        ]);

        foreach ($fields as $field) {
            if ($field->type === 'enum' && !empty($field->options)) {
                (new EnumGenerator())->generate($modelName, $field->toArray(), $this);
            }
        }

        $fieldsArray = collect($fields)->map(fn($f) => $f->toArray())->toArray();

        (new MigrationGenerator())->generate($modelName, $fieldsArray);
        (new ModelGenerator())->generate($modelName, $fieldsArray);
        (new FactoryGenerator())->generate($modelName, $fieldsArray);
        (new SeederGenerator())->generate($modelName, $fieldsArray);
        (new DatabaseGenerator())->generate($modelName);
    }

    protected function generateBusinessLayer(string $modelName, array $fields): void
    {
        (new SchemaGenerator())->generate($modelName, $fields);

        $this->call('make:controller', [
            'name' => "{$modelName}Controller"
        ]);
        (new ControllerGenerator())->generate($modelName, $fields);

        $this->call('make:policy', [
            'name' => "{$modelName}Policy",
            '--model' => $modelName
        ]);
        (new PolicyGenerator())->generate($modelName);

        $fieldsArray = collect($fields)->map(fn($f) => $f->toArray())->toArray();
        
        $this->call('make:request', [
            'name' => "{$modelName}/Store{$modelName}Request"
        ]);
        $this->call('make:request', [
            'name' => "{$modelName}/Update{$modelName}Request"
        ]);

        (new RequestGenerator())->generate($modelName, $fieldsArray);

        $this->call('make:test', [
            'name' => "{$modelName}Test"
        ]);

        (new TestGenerator())->generate($modelName, $fieldsArray);
    }

    protected function generateFrontendLayer(string $modelName, array $fields): void
    {

        $fieldsArray = collect($fields)->map(fn($f) => $f->toArray())->toArray();

        (new IndexViewGenerator())->generate($modelName, $fieldsArray);
        (new FormViewGenerator())->generate($modelName, $fieldsArray);
        (new TranslationGenerator())->generate($modelName, $fieldsArray);
        (new RouteGenerator())->generate($modelName);
        (new NavigationGenerator())->generate($modelName);
        (new WidgetGenerator())->generate($modelName, $fieldsArray);
    }
}