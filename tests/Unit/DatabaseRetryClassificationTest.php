<?php

namespace Tests\Unit;

use App\Services\Recommendation\PreferenceAdaptationService;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use PDOException;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Stage 4.2.2: retry classification must distinguish transient database
 * errors from permanent ones using SQLSTATE/vendor codes — never by
 * catching every QueryException blindly, and never by message matching.
 */
class DatabaseRetryClassificationTest extends TestCase
{
    private function queryException(string $sqlState, int $driverCode): QueryException
    {
        $pdo = new PDOException('db error');
        $pdo->errorInfo = [$sqlState, $driverCode, 'vendor message'];

        return new QueryException('mysql', 'insert into t values (?)', [], $pdo);
    }

    private function uniqueViolation(string $sqlState, int $driverCode): UniqueConstraintViolationException
    {
        $pdo = new PDOException('db error');
        $pdo->errorInfo = [$sqlState, $driverCode, 'vendor message'];

        return new UniqueConstraintViolationException('mysql', 'insert into t values (?)', [], $pdo);
    }

    private function classifyTransient(QueryException $e): bool
    {
        $method = new ReflectionMethod(PreferenceAdaptationService::class, 'isTransientDatabaseError');
        $method->setAccessible(true);

        return (bool) $method->invoke(app(PreferenceAdaptationService::class), $e);
    }

    private function classifyUnique(\Throwable $e): bool
    {
        $method = new ReflectionMethod(PreferenceAdaptationService::class, 'isUniqueViolation');
        $method->setAccessible(true);

        return (bool) $method->invoke(app(PreferenceAdaptationService::class), $e);
    }

    public function test_mysql_deadlock_is_transient(): void
    {
        $this->assertTrue($this->classifyTransient($this->queryException('40001', 1213)));
    }

    public function test_mysql_lock_wait_timeout_is_transient(): void
    {
        $this->assertTrue($this->classifyTransient($this->queryException('HY000', 1205)));
    }

    public function test_serialization_failure_sqlstate_is_transient(): void
    {
        $this->assertTrue($this->classifyTransient($this->queryException('40001', 0)));
    }

    public function test_sqlite_busy_and_locked_are_transient(): void
    {
        $this->assertTrue($this->classifyTransient($this->queryException('HY000', 5)));
        $this->assertTrue($this->classifyTransient($this->queryException('HY000', 6)));
    }

    public function test_data_too_long_is_not_transient(): void
    {
        $this->assertFalse($this->classifyTransient($this->queryException('22001', 1406)));
    }

    public function test_foreign_key_violation_is_not_transient(): void
    {
        $this->assertFalse($this->classifyTransient($this->queryException('23000', 1452)));
    }

    public function test_syntax_error_is_not_transient(): void
    {
        $this->assertFalse($this->classifyTransient($this->queryException('42000', 1064)));
    }

    public function test_unique_violation_detection(): void
    {
        $this->assertTrue($this->classifyUnique($this->uniqueViolation('23000', 1062)));
        $this->assertTrue($this->classifyUnique($this->queryException('23000', 1062)));
        $this->assertFalse($this->classifyUnique($this->queryException('40001', 1213)));
        $this->assertFalse($this->classifyUnique(new \RuntimeException('boom')));
    }
}
