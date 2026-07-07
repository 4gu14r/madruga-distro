<?php

namespace Tests\Unit;

use App\Services\ModuleGenerator\Frontend\FormViewGenerator;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class FormViewGeneratorTest extends TestCase
{
    protected function tearDown(): void
    {
        File::deleteDirectory(resource_path('js/Pages/GeneratedTestModels'));

        parent::tearDown();
    }

    public function test_it_renders_foreign_key_fields_even_when_not_marked_for_form(): void
    {
        $generator = new FormViewGenerator();

        $generator->generate('GeneratedTestModel', [
            [
                'name' => 'project_id',
                'type' => 'integer',
                'is_foreign' => true,
                'relation' => 'project',
                'relation_display_form' => 'name',
                'show_in_form' => false,
            ],
            [
                'name' => 'title',
                'type' => 'string',
                'show_in_form' => true,
            ],
        ]);

        $path = resource_path('js/Pages/GeneratedTestModels/Form.vue');

        $this->assertFileExists($path);

        $content = File::get($path);

        $this->assertStringContainsString('id="project_id"', $content);
        $this->assertStringContainsString('v-model="form.project_id"', $content);
    }
}
