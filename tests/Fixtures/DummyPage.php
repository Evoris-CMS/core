<?php

namespace Evoris\Core\Tests\Fixtures;

use Evoris\Core\Atrribute\Page;

#[Page(name: 'dummy', template: '@evoris/dummy.html.twig')]
final class DummyPage
{
    public string $content = '';
}
