<?php

namespace Evoris\Core\Page;

/**
 * Marker interface for page payload classes.
 *
 * Implementing this interface is optional for host-defined page types; it is
 * only required for pages that should round-trip through the PageNormalizer.
 * Page classes must stay Symfony-Serializer-friendly (public properties or
 * getters, no unserializable members).
 */
interface PageInterface
{
}
