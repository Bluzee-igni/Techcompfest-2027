<?php

namespace App\Services\Python\Exceptions;

/** Python returned 200 but the payload violates the B-1 response contract. */
class InvalidProfileInferenceResponseException extends ProfileInferenceException {}
