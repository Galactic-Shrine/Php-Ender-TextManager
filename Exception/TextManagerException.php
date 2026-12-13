<?php

declare(strict_types=1);

namespace GalacticShrine\Ender\TextManager\Exception;

use RuntimeException;

class TextManagerException extends RuntimeException implements \GalacticShrine\Translation\Contracts\TranslatableExceptionInterface
{
    use \GalacticShrine\Translation\Contracts\PublicException;
}
