<?php

namespace App\Platby;

use RuntimeException;

/** Platba se zasekla a sama se nevyřeší (HlidaniPlateb) – vždy kategorie platby. */
class PlatbaVisi extends RuntimeException {}
