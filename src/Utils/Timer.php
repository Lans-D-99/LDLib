<?php
namespace LDLib\Utils\Timer;

use DateTimeImmutable;
use LDLib\Database\LDPDO;
use LDLib\ErrorType;
use LDLib\Logger\Logger;
use LDLib\Logger\LogLevel;
use LDLib\OperationResult;
use LDLib\Utils\DateUtils\DateUtils;
use Swoole\Timer as SwooleTimer;

enum PeriodicType {
    case YEARLY;
    case MONTHLY;
    case WEEKLY;
    case DAILY;
    case HOURLY;
    case SECONDLY;
}

class Timer {
    public static function addPeriodicAt(?LDPDO $pdo, string $name, \DateTimeInterface $periodicDate, PeriodicType $periodicType, callable $f, bool $doCatchup=false, mixed ...$params) {
        Logger::log(LogLevel::INFO, 'Timer • Periodics', "Adding periodic '$name'. Periodic Date: '".$periodicDate->format('Y-m-d H:i:s')."'; Periodic Type: {$periodicType->name}.");
        $periodicDate = DateTimeImmutable::createFromInterface($periodicDate);
        $pdo ??= new LDPDO();
        $row = self::getOrCreatePeriodicRow($pdo,$name);

        if ($doCatchup) {
            if ($row !== false && !empty($row['next_trigger_date'])) {
                $nextTriggerDate = new \DateTimeImmutable($row['next_trigger_date']);
                Logger::log(LogLevel::INFO, 'Timer • Periodics', "'$name' CATCHUP. Should have triggered at: ".$nextTriggerDate->format('Y-m-d H:i:s'));
                $now = new \DateTimeImmutable();
                if ($nextTriggerDate <= $now) self::triggerPeriodic($pdo,$name,$periodicDate,$periodicType,$f);
                return;
            }
        }

        $nextTriggerDate = self::getNextDateFromPeriodicType($periodicDate,$periodicType);
        $nextMs = DateUtils::intervalToMs(new \DateTimeImmutable()->diff($nextTriggerDate));
        if ($nextMs <= 1) { $nextMs = 1000; }
        Logger::log(LogLevel::INFO, 'Timer • Periodics', "'$name' next trigger at: ".$nextTriggerDate->format('Y-m-d H:i:s').' (in '.($nextMs*0.001).'s).');
        SwooleTimer::after($nextMs,fn() => self::triggerPeriodic(null,$name,$periodicDate,$periodicType,$f,$params));
    }

    private static function triggerPeriodic(?LDPDO $pdo, string $name, ?\DateTimeInterface $periodicDate, PeriodicType $periodicType, callable $f, mixed ...$params):OperationResult {
        $pdo ??= new LDPDO();
        $lockName = "periodic-$name";
        if (!$pdo->getLock($lockName,5)) return OperationResult::error(ErrorType::DATABASE_ERROR, "Couldn't get lock for period '$name'.");

        $triggerDate = new \DateTimeImmutable();
        $periodicDate ??= $triggerDate;
        $nextTriggerDate = self::getNextDateFromPeriodicType($periodicDate,$periodicType);
        Logger::log(LogLevel::INFO, 'Timer • Periodics', "'$name' exec start.");
        $f();
        Logger::log(LogLevel::TRACE, 'Timer • Periodics', "'$name' exec end.");
        $stmt = $pdo->prepare('UPDATE ldlib_periodics SET last_trigger_date=?, next_trigger_date=? WHERE name=?');
        $stmt->execute([$triggerDate->format('Y-m-d H:i:s.u'),$nextTriggerDate->format('Y-m-d H:i:s.u'),$name]);

        $nextMs = DateUtils::intervalToMs(new \DateTimeImmutable()->diff($nextTriggerDate));
        if ($nextMs <= 1) { $nextMs = 1000; }
        Logger::log(LogLevel::INFO, 'Timer • Periodics', "'$name' next trigger at: ".$nextTriggerDate->format('Y-m-d H:i:s').' (in '.($nextMs*0.001).'s).');
        SwooleTimer::after($nextMs,fn() => self::triggerPeriodic(null,$name,$periodicDate,$periodicType,$f,$params));

        return OperationResult::success();
    }

    public static function getPeriodicRow(LDPDO $pdo, string $name) {
        $stmt = $pdo->prepare('SELECT * FROM ldlib_periodics WHERE name=?');
        $stmt->execute([$name]);
        return $stmt->fetch();
    }


    private static function createPeriodicRow(LDPDO $pdo, string $name) {
        $stmt = $pdo->prepare('INSERT INTO ldlib_periodics(name,creation_date) VALUES(?,?) RETURNING *');
        $stmt->execute([$name,new \DateTimeImmutable()->format('Y-m-d H:i:s.u')]);
        return $stmt->fetch();
    }

    private static function getOrCreatePeriodicRow(LDPDO $pdo, string $name) {
        $row = self::getPeriodicRow($pdo,$name);
        if ($row === false) $row = self::createPeriodicRow($pdo,$name);
        return $row;
    }

    public static function getNextDateFromPeriodicType(\DateTimeInterface $date, PeriodicType $periodicType, bool $mustBeInFuture=true):DateTimeImmutable {
        $now = new DateTimeImmutable();
        $date = DateTimeImmutable::createFromInterface($date);
        switch ($periodicType) {
            case PeriodicType::YEARLY:
                $res = $date->modify('+1 year');
                if (!$mustBeInFuture || $res >= $now) return $res;
                $date2 = $now->modify('+1 year');
                return new DateTimeImmutable($date2->format('Y').$date->format('-m-d H:i:s'));
            case PeriodicType::MONTHLY:
                $res = $date->modify('+1 month');
                if (!$mustBeInFuture || $res >= $now) return $res;
                $date2 = $now->modify('+1 month');
                return new DateTimeImmutable($date2->format('Y-m').$date->format('-d H:i:s'));
            case PeriodicType::WEEKLY:;
                $res = $date->modify('+1 week');
                if (!$mustBeInFuture || $res >= $now) return $res;
                $date2 = $now->modify('+1 week');
                return new DateTimeImmutable($date2->format('Y-m-d').' '.$date->format('H:i:s'));
            case PeriodicType::DAILY:
                $res = $date->modify('+1 day');
                if (!$mustBeInFuture || $res >= $now) return $res;
                $date2 = $now->modify('+1 day');
                return new DateTimeImmutable($date2->format('Y-m-d').' '.$date->format('H:i:s'));
            case PeriodicType::HOURLY:
                $res = $date->modify('+1 hour');
                if (!$mustBeInFuture || $res >= $now) return $res;
                $date2 = $now->modify('+1 hour');
                return new DateTimeImmutable($date2->format('Y-m-d H').$date->format(':i:s'));
            case PeriodicType::SECONDLY:
                $res = $date->modify('+1 second');
                if (!$mustBeInFuture || $res >= $now) return $res;
                return $now->modify('+1 second');
            default: throw new \Exception('Not implemented');
        }
    }
}
?>