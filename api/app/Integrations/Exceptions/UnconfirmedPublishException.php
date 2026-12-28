<?php

namespace App\Integrations\Exceptions;

/** Se envió la publicación y la red no contestó: no se sabe si salió. No se reintenta sola, para no publicar dos veces. */
class UnconfirmedPublishException extends FatalPublishException {}
