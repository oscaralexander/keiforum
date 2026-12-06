<?php

namespace Tests\Feature;

use Tests\TestCase;

class BtnSpinnerTest extends TestCase
{
    public function test_submit_button_renders_loader_spinner(): void
    {
        $html = (string) $this->blade('<x-btn primary submit>Reageren</x-btn>');

        $this->assertStringContainsString('type="submit"', $html);
        $this->assertMatchesRegularExpression('/<svg class="icon btn__spinner"[^>]*>\s*<use href="[^"]*#loader-circle"/', $html);
    }

    public function test_regular_button_does_not_render_loader_spinner(): void
    {
        $html = (string) $this->blade('<x-btn primary>Annuleren</x-btn>');

        $this->assertStringNotContainsString('btn__spinner', $html);
    }

    public function test_link_button_does_not_render_loader_spinner(): void
    {
        $html = (string) $this->blade('<x-btn href="/nieuw" submit>Nieuw</x-btn>');

        $this->assertStringNotContainsString('btn__spinner', $html);
    }
}
