<?php

namespace App\Support;

use RuntimeException;
use Throwable;

class WordEnPdfException extends RuntimeException
{
    /**
     * @param  bool  $installation  vrai si LibreOffice ou son Python manquent sur le serveur
     */
    public function __construct(public readonly bool $installation, ?Throwable $previous = null)
    {
        parent::__construct($installation
            ? 'L\'export PDF n\'est pas encore installé sur ce serveur.'
            : 'La conversion en PDF n\'a pas abouti.', 0, $previous);
    }
}
