<?php

namespace App\Services\Python\Exceptions;

/** HTTP 503 or other 5xx from the Python service. */
class ProfileInferenceUnavailableException extends ProfileInferenceException {}
