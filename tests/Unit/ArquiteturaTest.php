<?php

declare(strict_types=1);

// Regras sobre o próprio código: sem dd(), dump(), var_dump() ou die() esquecidos...
arch()->preset()->php();

// ...e sem funções inseguras, como md5(), eval() ou exec().
arch()->preset()->security();
