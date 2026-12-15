<?php

namespace App\Services\Python\Exceptions;

/** HTTP 401 from the Python service (missing/invalid service token). */
class ProfileInferenceAuthenticationException extends ProfileInferenceException {}
