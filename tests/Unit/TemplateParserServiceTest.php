<?php

namespace Tests\Unit;

use App\Services\Campaigns\TemplateParserService;
use PHPUnit\Framework\TestCase;

class TemplateParserServiceTest extends TestCase
{
    private TemplateParserService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new TemplateParserService();
    }

    public function test_it_resolves_spintax_options(): void
    {
        $template = "{Hi|Hello|Hey}";
        $results = [];

        for ($i = 0; $i < 20; $i++) {
            $parsed = $this->service->parseSpintax($template);
            $this->assertContains($parsed, ['Hi', 'Hello', 'Hey']);
            $results[$parsed] = true;
        }

        // With 20 iterations, should pick more than 1 option
        $this->assertGreaterThan(1, count($results));
    }

    public function test_it_resolves_nested_spintax(): void
    {
        $template = "{Quick|{Fast|Speedy}} service";
        $results = [];

        for ($i = 0; $i < 20; $i++) {
            $parsed = $this->service->parseSpintax($template);
            $this->assertContains($parsed, ['Quick service', 'Fast service', 'Speedy service']);
            $results[$parsed] = true;
        }

        $this->assertGreaterThan(1, count($results));
    }

    public function test_it_replaces_variables_with_fallback(): void
    {
        $template = "Hi {{ first_name | there }}, welcome to {{ company | our platform }}.";

        // Case 1: Variables provided
        $res1 = $this->service->parseVariables($template, [
            'first_name' => 'Alice',
            'company' => 'Acme Corp',
        ]);
        $this->assertEquals("Hi Alice, welcome to Acme Corp.", $res1);

        // Case 2: Variables empty/null -> fallbacks should trigger
        $res2 = $this->service->parseVariables($template, [
            'first_name' => '',
            'company' => null,
        ]);
        $this->assertEquals("Hi there, welcome to our platform.", $res2);

        // Case 3: Variables not passed at all
        $res3 = $this->service->parseVariables($template, []);
        $this->assertEquals("Hi there, welcome to our platform.", $res3);
    }

    public function test_full_parse_combining_spintax_and_variables(): void
    {
        $template = "{Hey|Hi} {{first_name | friend}}, are you at {{company | your company}}?";
        $parsed = $this->service->parse($template, ['first_name' => 'David']);

        $this->assertMatchesRegularExpression('/^(Hey|Hi) David, are you at your company\?$/', $parsed);
    }
}
