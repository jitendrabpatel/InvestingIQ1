<?php

namespace App\Support;

use Illuminate\Database\LostConnectionDetector;
use PDOException;

final class DatabaseFailure
{
    public static function driverCode(PDOException $error): int
    {
        $cause = $error->getPrevious() ?? $error;
        if (isset($error->errorInfo[1])) {
            return (int) $error->errorInfo[1];
        }
        if (preg_match('/^SQLSTATE\[[A-Z0-9]+\] \[(\d+)\]/', $cause->getMessage(), $matches)) {
            return (int) $matches[1];
        }

        return (int) $cause->getCode();
    }

    public static function refusedDuringConnect(PDOException $error): bool
    {
        $code = self::driverCode($error);

        return in_array($code, [1040, 1203], true)
            || ($code === 2002 && str_contains($error->getMessage(), 'Operation not permitted'));
    }

    public static function unavailable(PDOException $error): bool
    {
        return in_array(self::driverCode($error), [1040, 1203, 2002, 2003, 2006, 2013], true)
            || (new LostConnectionDetector)->causedByLostConnection($error->getPrevious() ?? $error);
    }
}
