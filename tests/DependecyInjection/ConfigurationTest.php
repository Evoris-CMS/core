<?php

namespace Evoris\Core\Tests\DependecyInjection;

use Evoris\Core\DependecyInjection\Configuration;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Processor;

final class ConfigurationTest extends TestCase
{
    public function testPagesDefaultsToEmptyArray(): void
    {
        $config = (new Processor())->processConfiguration(new Configuration(), []);

        self::assertSame(['pages' => []], $config);
    }

    public function testPagesAcceptsAList(): void
    {
        $config = (new Processor())->processConfiguration(new Configuration(), [
            ['pages' => ['App\Page\Landing', 'App\Page\Blog']],
        ]);

        self::assertSame(['App\Page\Landing', 'App\Page\Blog'], $config['pages']);
    }

    public function testScalarPagesValueIsCastToArray(): void
    {
        $config = (new Processor())->processConfiguration(new Configuration(), [
            ['pages' => 'App\Page\Landing'],
        ]);

        self::assertSame(['App\Page\Landing'], $config['pages']);
    }
}
