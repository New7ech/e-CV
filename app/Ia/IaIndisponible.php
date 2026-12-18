<?php

namespace App\Ia;

use RuntimeException;

/**
 * Le texte n'a pas pu être rédigé par l'IA (clé absente, réseau, service).
 * Le message est destiné à l'utilisateur.
 */
class IaIndisponible extends RuntimeException
{
}
