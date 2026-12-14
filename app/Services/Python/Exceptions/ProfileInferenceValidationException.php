<?php

namespace App\Services\Python\Exceptions;

/** HTTP 422/413 (request rejected by Python validation or size limit). */
class ProfileInferenceValidationException extends ProfileInferenceException {}
