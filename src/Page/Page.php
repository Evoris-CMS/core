<?php

namespace Evoris\Core\Page;

use Evoris\Core\Atrribute as Core;

#[Core\Page(name: 'page', template: '@evoris/page.html.twig')]
final class Page implements PageInterface
{
    public function __construct(public string $content = '')
    {
    }

    public function content(): string
    {
        return $this->content;
    }
}
