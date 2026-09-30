<?php

namespace App\Dian;

use RuntimeException;

/** La DIAN ya tiene este número con otro CUFE (regla 90): reenviarlo no sirve, hay que revisarlo en su portal. */
class YaProcesada extends RuntimeException {}
