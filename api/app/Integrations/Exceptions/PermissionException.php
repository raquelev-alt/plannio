<?php

namespace App\Integrations\Exceptions;

/** La red respondió que falta un permiso o una aprobación de la aplicación. No se arregla reintentando: lo resuelve quien administra. */
class PermissionException extends FatalPublishException {}
