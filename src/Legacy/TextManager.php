<?php

declare(strict_types=1);

namespace Ender\TextManager;

/** @deprecated Use GalacticShrine\Ender\TextManager\TextManager instead. */
class TextManager extends \GalacticShrine\Ender\TextManager\TextManager
{
    public function __construct(string $defaultLanguage = 'en')
    {
        // Load the old exception name as an alias before a call can throw.
        class_exists(\Ender\TextManager\Exception\TextManagerException::class);
        parent::__construct($defaultLanguage);
    }
}
