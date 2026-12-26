<?php

namespace App\Integrations\Exceptions;

/** El acceso venció o fue revocado: no se reintenta; se marca acción administrativa. */
class TokenExpiredException extends \RuntimeException {}
