<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Vue compiles whatever HTML it is mounted on, so mounting it on a page would
 * run any {{ }} in user text as code (stored XSS).
 */
class VueMountTest extends TestCase
{
    public function test_the_bundle_cannot_compile_templates_in_the_browser()
    {
        foreach ([base_path('vite.config.js'), ...$this->scripts()] as $file) {
            $this->assertDoesNotMatchRegularExpression(
                '#vue/dist/|vue\.esm#',
                File::get($file),
                "{$file} must use Vue's default runtime-only build."
            );
        }
    }

    public function test_vue_is_only_mounted_on_elements_that_ask_for_a_component()
    {
        $mounts = [];

        foreach ($this->scripts() as $file) {
            preg_match_all('/\.mount\(([^)]*)\)/', File::get($file), $matches);

            array_push($mounts, ...$matches[1]);
        }

        $this->assertSame(['element'], $mounts);
        $this->assertStringContainsString(
            'querySelectorAll("[data-vue]")',
            File::get(resource_path('js/vue-components.js'))
        );
    }

    protected function scripts(): array
    {
        return collect(File::allFiles(resource_path('js')))
            ->filter(fn ($file) => in_array($file->getExtension(), ['js', 'vue']))
            ->map(fn ($file) => $file->getPathname())
            ->values()
            ->all();
    }
}
