<?php
/*****************************************************************************
 * This file is part of LDLib and subject to the Version 2.0 of the          *
 * Apache License, you may not use this file except in compliance            *
 * with the License. You may obtain a copy of the License at :               *
 *                                                                           *
 *                http://www.apache.org/licenses/LICENSE-2.0                 *
 *                                                                           *
 * Unless required by applicable law or agreed to in writing, software       *
 * distributed under the License is distributed on an "AS IS" BASIS,         *
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.  *
 * See the License for the specific language governing permissions and       *
 * limitations under the License.                                            *
 *                                                                           *
 *                Author: Lans.D <lans.d.99@protonmail.com>                  *
 *                                                                           *
 *****************************************************************************/
namespace LDLib\Utils\DateUtils;

use DateInterval;
use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use LDLib\ErrorType;
use LDLib\OperationResult;

class DateUtils {
    public static function intervalToMs(\DateInterval $interval):int {
        return (int)(($interval->days*86400+$interval->h*3600+$interval->i*60+$interval->s)*1000+$interval->f*1000);
    }
}

function date_at_start_of_day(string $dateString) {
    return new DateTime(new DateTimeImmutable($dateString)->format('Y-m-d'));
}

function date_at_end_of_day(string $dateString) {
    return new DateTime(new DateTimeImmutable($dateString)->format('Y-m-d 23:59:59.999999'));
}

function date_at_start_of_week(string $dateString, bool $startIsSunday=false) {
    $dt = new DateTime(new DateTimeImmutable($dateString)->format('Y-m-d'));
    if ($startIsSunday) {
        $dayOfWeek = (int)$dt->format('w');
        if ($dayOfWeek > 0) $dt->sub(new DateInterval('P'.$dayOfWeek.'D'));
    } else {
        $dayOfWeek = (int)$dt->format('N');
        if ($dayOfWeek > 1) $dt->sub(new DateInterval('P'.($dayOfWeek-1).'D'));
    }
    return $dt;
}

function date_at_end_of_week(string $dateString, bool $startIsSunday=false) {
    $dt = new DateTime(new DateTimeImmutable($dateString)->format('Y-m-d 23:59:59.999999'));
    if ($startIsSunday) {
        $dayOfWeek = (int)$dt->format('w');
        if ($dayOfWeek < 6) $dt->add(new DateInterval('P'.(6-$dayOfWeek).'D'));
    } else {
        $dayOfWeek = (int)$dt->format('N');
        if ($dayOfWeek < 7) $dt->add(new DateInterval('P'.(7-$dayOfWeek).'D'));
    }
    return $dt;
}

function date_at_start_of_month(string $dateString) {
    return new DateTime(new DateTimeImmutable($dateString)->format('Y-m'));
}

function date_at_end_of_month(string $dateString) {
    $dt = new DateTime(new DateTimeImmutable($dateString)->format('Y-m-01 23:59:59.999999'));
    $dt->add(new DateInterval('P1M'))->sub(new DateInterval('P1D'));
    return $dt;
}

function stringToDateTime(string $s, ?DateTimeZone $tz=null):?Datetime {
    try { $d = new DateTime(dateStringConvert($s),$tz); } catch (\DateMalformedStringException $e) { return null; }
    return $d;
}

function stringToDateTimeImmutable(string $s, ?DateTimeZone $tz=null):?DateTimeImmutable {
    try { $d = new DateTimeImmutable(dateStringConvert($s),$tz); } catch (\DateMalformedStringException $e) { return null; }
    return $d;
}

function dayToInt(string $s):int {
    if (preg_match('/^\s*(?:monday|mon)\s*$/i',$s)) return 0;
    if (preg_match('/^\s*(?:tuesday|tue)\s*$/i',$s)) return 1;
    if (preg_match('/^\s*(?:wednesday|wed)\s*$/i', $s)) return 2;
    if (preg_match('/^\s*(?:thursday|thu)\s*$/i', $s)) return 3;
    if (preg_match('/^\s*(?:friday|fri)\s*$/i', $s)) return 4;
    if (preg_match('/^\s*(?:saturday|sat)\s*$/i', $s)) return 5;
    if (preg_match('/^\s*(?:sunday|sun)\s*$/i', $s)) return 6;
    throw new \Exception();
}

function timeToDayMinutes(string $s):int {
    if (!preg_match('/^\s*(\d\d?)(?:(?:h|:)(\d\d?))?\s*(am|pm)?\s*$/i',$s,$m)) throw new \Exception();
    $hours = (int)$m[1];
    $minutes = (int)($m[2]??0);
    $is12h = isset($m[3]);
    if ($minutes < 0 || $minutes > 59) throw new \Exception();
    if ($is12h) {
        if ($hours < 1 || $hours > 12) throw new \Exception();
        if (strtolower($m[3]) === 'am') return $hours === 12 ? $minutes : $hours*60+$minutes;
        if (strtolower($m[3]) === 'pm') return $hours === 12 ? 12*60+$minutes : ($hours+12)*60+$minutes;
    } else {
        if ($hours < 0 || $hours > 23) throw new \Exception();
        return $hours*60+$minutes;
    }
    throw new \Exception();
}

function dayIntervalToInt(string $s):array {
    if (!preg_match('/(?(DEFINE)(?\'day\'monday|mon|tuesday|tue|wednesday|wed|thursday|thu|friday|fri|saturday|sat|sunday|sun))^\s*((?P>day))\s*-\s*((?P>day))$/i',$s,$m)) throw new \Exception();
    $v1 = dayToInt($m[2]);
    $v2 = dayToInt($m[3]);
    if ($v1 >= $v2) throw new \Exception();
    return [$v1,$v2];
}

function dateStringConvert(string $s):string {
    $s = preg_replace_callback(
        '/(january|february|march|april|may|june|july|august|september|october|november|december|jan|feb|mar|apr|may|jun|jul|aug|sep|sept|oct|nov|dec|I|II|III|IV|V|VI|VII|VIII|IX|X|XI|XII) (\d{1,2}) (\d{1,2}(?:am|pm))/i',
        function ($matches) {
            $sHour = stringToDateTimeImmutable($matches[3])?->format('H:i:s');
            if ($sHour == null) return $matches[0];
            return  "{$matches[1]} {$matches[2]} $sHour";
        },
        $s
    );
    $s = preg_replace_callback(
        '/(?(DEFINE)(?\'units\'ms|µs|(?:(?:msec|millisecond|µsec|microsecond|usec|sec|second|min|minute|hour|day|fortnight|forthnight|month|year|week|weekday)s?)))in (\d) ((?P>units))(?: and (\d) ((?P>units)))?/i',
        function ($matches) {
            $result = "+{$matches[2]} $matches[3]";
            if (!empty($matches[4])) { $result .= " +{$matches[4]} $matches[5]"; }
            return $result;
        },
        $s
    );
    return $s;
}

class Day {
    public function __construct(public int $year, public int $month, public int $day) { }

    public function getDayName() {
        $date = $this->toDateTimeImmutable();
        $iDay = $date->format('N')-1;
        return match ($iDay) {
            0 => 'Monday',
            1 => 'Tuesday',
            2 => 'Wednesday',
            3 => 'Tuesday',
            4 => 'Friday',
            5 => 'Saturday',
            6 => 'Sunday'
        };
    }

    public function toString():string { return "$this->year-".str_pad($this->month,2,'0',STR_PAD_LEFT).'-'.str_pad($this->day,2,'0',STR_PAD_LEFT); }
    public function toDateTime():DateTime { return new \DateTime("{$this->year}-{$this->month}-{$this->day}"); }
    public function toDateTimeImmutable():DateTimeImmutable { return new \DateTimeImmutable("{$this->year}-{$this->month}-{$this->day}"); }

    public static function fromString(string $sDay) {
        if (!preg_match('/^\s*monday|mon|tuesday|tue|wednesday|wed|thursday|thu|friday|fri|saturday|sat|sunday|sun|\d{4}-\d\d?-\d\d?|\d\d?|\d\d(?:th|st|nd|rd)?\s*\w{3,}\s*$/i',$sDay,$m))
            return OperationResult::error(ErrorType::INVALID_DATA,"Invalid string '$sDay'.");
        try { $date = new \DateTimeImmutable($sDay); } catch (\Exception $e) { return OperationResult::error(ErrorType::INVALID_DATA,"Invalid string '$sDay'."); }
        $year = (int)$date->format('Y');
        $month = (int)$date->format('m');
        $day = (int)$date->format('d');
        return new self($year,$month,$day);
    }
}
class Time {
    public function __construct(public int $milliseconds) { }

    public function asMilliseconds() { return $this->milliseconds; }
    public function asSeconds() { return $this->milliseconds*0.001; }
    public function asMinutes() { return ($this->milliseconds*0.001)/60; }
    public function asHours() { return (($this->milliseconds*0.001)/60)/60; }
    public function asTimeString() {
        $hours = str_pad((int)$this->asHours(),2,'0',STR_PAD_LEFT);
        $minutes = str_pad((int)($this->asMinutes()%60),2,'0',STR_PAD_LEFT);
        $seconds = str_pad((int)($this->asSeconds()%60),2,'0',STR_PAD_LEFT);
        return "$hours:$minutes:$seconds";
    }

    public function format(string $format):string {
        $H = str_pad((int)$this->asHours(),2,'0',STR_PAD_LEFT);
        $i = str_pad((int)($this->asMinutes()%60),2,'0',STR_PAD_LEFT);
        $s = str_pad((int)($this->asSeconds()%60),2,'0',STR_PAD_LEFT);
        return str_replace(['H','i','s'],[$H,$i,$s],$format);
    }
    public static function fromString(string $sDay) {
        $err = new OperationResult(ErrorType::INVALID_DATA,"Invalid string '$sDay'.");
        if (!preg_match('/^\s*(\d\d?)(?:(?:h|:)(\d\d?))?\s*(am|pm)?\s*$/i',$sDay,$m))
            return $err;

        $hours = (int)$m[1];
        $minutes = (int)($m[2]??0);
        $is12h = isset($m[3]);
        if ($minutes < 0 || $minutes > 59) return $err;
        if ($is12h) {
            if ($hours < 1 || $hours > 12) return $err;
            if (strtolower($m[3]) === 'am') $result = $hours === 12 ? $minutes*60*1000 : ($hours*60+$minutes)*60*1000;
            else $result = $hours === 12 ? (12*60+$minutes)*60*1000 : (($hours+12)*60+$minutes)*60*1000;
        } else {
            if ($hours < 0 || $hours > 23) throw new \Exception();
            $result = ($hours*60+$minutes)*60*1000;
        }

        return new self($result);
    }
}

class DayInterval {
    public HourIntervals $hourIntervals;
    public bool $hasMultipleDays;

    public function __construct(public int $day1, public ?int $day2=null) {
        if (!isset($day2)) $this->day2 = $day2 = $day1;
        if ($this->day1 > $this->day2) throw new \Exception();
        $this->hasMultipleDays = $this->day1 !== $this->day2;
        $this->hourIntervals = new HourIntervals();
    }

    public function addHourInterval(HourInterval $hi) {
        $this->hourIntervals->addHourInterval($hi);
    }

    public function hasDay(int $i) { return $i >= $this->day1 && $i <= $this->day2; }

    public function toArray():array { return [$this->day1,$this->day2]; }

    public function clone():self {
        $o = new self($this->day1,$this->day2);
        foreach ($this->hourIntervals->aMerged as $hi) $o->addHourInterval($hi->clone());
        return $o;
    }

    public static function makeMerge(DayInterval $di1, DayInterval $di2):self|false {
        if ($di1->hasMultipleDays || $di2->hasMultipleDays) return false;
        $o = $di1->clone();
        foreach ($di2->hourIntervals->aMerged as $hi) $o->addHourInterval($hi->clone());
        return $o;
    }

    public static function fromString(string $s) {
        if (!preg_match('/(?(DEFINE)(?\'day\'monday|mon|tuesday|tue|wednesday|wed|thursday|thu|friday|fri|saturday|sat|sunday|sun))^\s*((?P>day))\s*(?:-\s*((?P>day)))?\s*(?:\:\s*((?:,?\s*\d\d?(?:(?:h|:)\d\d?)?\s*(?:am|pm)?\s*-\s*\d\d?(?:(?:h|:)\d\d?)?\s*(?:am|pm)?)+))\s*;?\s*$/i',$s,$m))
            throw new \Exception();
        $day1 = dayToInt($m[2]);
        $day2 = empty($m[3]) ? null : dayToInt($m[3]);
        $o = new self($day1,$day2);
        if (!empty($m[4])) {
            $aIntervals = explode(',',$m[4],20);
            foreach ($aIntervals as $s2) if (!empty($s2)) { $o->addHourInterval(HourInterval::fromString($s2)); }
        }
        return $o;
    }
}
class DayIntervals {
    /** @var DayInterval[] */
    public array $intervals = [];
    /** @var DayInterval[] */
    public array $aMerged = [];
    /** @var DayInterval[] */
    public array $aIndividualized = [];

    public function __construct() { }

    public function addDayInterval(DayInterval $di) {
        $this->intervals[] = $di;
        for ($i=$di->day1; $i<=$di->day2; $i++) {
            $this->aIndividualized[$i] = !isset($this->aIndividualized[$i]) ? $di->clone() : DayInterval::makeMerge($this->aIndividualized[$i],$di);
        }

        $resMerged = [];
        $prev = null;
        for ($i=0; $i<8; $i++) {
            $di = $this->aIndividualized[$i]??null;
            if ($di == null) {
                if ($prev != null) {
                    $o = new DayInterval($prev->day1,$i-1);
                    foreach ($prev->hourIntervals->aMerged as $hi) $o->addHourInterval($hi);
                    $resMerged[] = $o;
                    $prev = null;
                }
            } else {
                if ($prev == null) { $prev = $di; }
                else if ($di->hourIntervals->equals($prev->hourIntervals)) continue;
                else {
                    $o = new DayInterval($prev->day1,$i-1);
                    foreach ($prev->hourIntervals->aMerged as $hi) $o->addHourInterval($hi);
                    $resMerged[] = $o;
                    $prev = $di;
                }
            }
        }
        $this->aMerged = $resMerged;
    }
}
class HourInterval {
    public function __construct(public int $dayMinutes1, public int $dayMinutes2) {
        if ($this->dayMinutes1 > $this->dayMinutes2) throw new \Exception();
    }

    public function toArray():array { return [$this->dayMinutes1,$this->dayMinutes2]; }

    public function clone():HourInterval {
        return new self($this->dayMinutes1,$this->dayMinutes2);
    }

    public static function makeMerge(HourInterval $h1, HourInterval $h2):HourInterval|false {
        if (!self::isColliding($h1,$h2)) return false;
        $low = $h1->dayMinutes1 > $h2->dayMinutes1 ? $h2->dayMinutes1 : $h1->dayMinutes1;
        $high = $h1->dayMinutes2 > $h2->dayMinutes2 ? $h1->dayMinutes2 : $h2->dayMinutes2;
        return new HourInterval($low,$high);
    }

    public static function isColliding(HourInterval $h1, HourInterval $h2):bool {
        if ($h1->dayMinutes1 >= $h2->dayMinutes1 && $h1->dayMinutes1 <= $h2->dayMinutes2) return true;
        if ($h1->dayMinutes2 >= $h2->dayMinutes1 && $h1->dayMinutes2 <= $h2->dayMinutes2) return true;
        return false;
    }

    public static function fromString(string $s) {
        if (!preg_match('/^\s*(\d\d?(?:(?:h|:)\d\d?)?\s*(?:am|pm)?)\s*-\s*(\d\d?(?:(?:h|:)\d\d?)?\s*(?:am|pm)?)\s*$/i',$s,$m)) throw new \Exception();
        $dayMinutes1 = timeToDayMinutes($m[1]);
        $dayMinutes2 = timeToDayMinutes($m[2])-1;
        if ($dayMinutes2 < 0) $dayMinutes2 += 60*24;
        return new self($dayMinutes1,$dayMinutes2);
    }
}
class HourIntervals {
    /** @var HourInterval[] */
    public array $intervals = [];
    /** @var HourInterval[] */
    public array $aMerged = [];

    public function __construct() { }

    public function addHourInterval(HourInterval $hi) {
        $res = array_merge($this->aMerged,[$hi]);
        $toUse = $hi;
        do {
            $bChanged = false;
            foreach ($res as $interval) {
                if ($interval !== $toUse && $hiMerge = HourInterval::makeMerge($interval,$toUse)) {
                    $bChanged = true;
                    $res = array_filter($res,fn($v) => $v !== $toUse && $v !== $interval);
                    $res[] = $hiMerge;
                    $toUse = $hiMerge;
                }
            }
        } while ($bChanged);

        $this->intervals[] = $hi;
        $this->aMerged = $res;
        usort($this->aMerged,function(HourInterval $hi1, HourInterval $hi2) {
            if ($hi1->dayMinutes1 > $hi2->dayMinutes1) return 1;
            if ($hi1->dayMinutes1 < $hi2->dayMinutes1) return -1;
            return 0;
        });
    }

    public function equals(HourIntervals $hi) {
        if (count($this->aMerged) !== count($hi->aMerged)) return false;
        for ($i=0; $i<count($this->aMerged); $i++)
            if ($this->aMerged[$i]->dayMinutes1 !== $hi->aMerged[$i]->dayMinutes1 || $this->aMerged[$i]->dayMinutes2 !== $hi->aMerged[$i]->dayMinutes2)
                return false;

        return true;
    }

    public static function makeMerge(HourIntervals $hi1, HourIntervals $hi2):HourIntervals {
        $o = $hi1->clone();
        foreach ($hi2->aMerged as $v) $o->addHourInterval($v);
        return $o;
    }

    public function clone():self {
        $o = new HourIntervals();
        foreach ($this->intervals as $v) $o->intervals[] = $v->clone();
        foreach ($this->aMerged as $v) $o->aMerged[] = $v->clone();
        return $o;
    }
}

class Calendar {
    public array $hourIntervals = [];

    public function __construct() { }

    public function addTimespan(\DateTimeInterface $date, HourInterval $hi) {
        $sDate = $date->format('Y-m-d');
        if (!isset($this->hourIntervals[$sDate])) $this->hourIntervals[$sDate] = [];
        $this->hourIntervals[$sDate][] = $hi->clone();
    }

    public function getTimespanOverlapsForDay(\DateTimeInterface $date) {
        $res = [];
        $sDate = $date->format('Y-m-d');
        if (!isset($this->hourIntervals[$sDate])) return $res;
        $hiArray = $this->hourIntervals[$sDate];

        $aIns = [];
        $aOuts = [];
        foreach ($hiArray as $hi) {
            assert($hi instanceof HourInterval);
            $aIns[] = $hi->dayMinutes1;
            $aOuts[] = $hi->dayMinutes2;
        }
        sort($aIns);
        sort($aOuts);
        $curr = null;
        $vCount = 0;
        while (count($aIns) > 0 || count($aOuts) > 0) {
            $next1 = array_find($aIns,fn($v) => $v >= $curr)??PHP_INT_MAX;
            $next2 = array_find($aOuts,fn($v) => $v >= $curr)??PHP_INT_MAX;
            if ($next1 <= $next2) {
                array_shift($aIns);
                if ($curr === null) { $curr = $next1; $vCount++; continue; }
                if ($curr !== $next1) $res[] = ['interval' => new HourInterval($curr,$next1), 'count' => $vCount];
                $vCount++;
                $curr = $next1;
            } else {
                array_shift($aOuts);
                if ($curr !== $next2) $res[] = ['interval' => new HourInterval($curr,$next2), 'count' => $vCount];
                $vCount--;
                $curr = $next2;
            }
        }
        if ($res[0]['interval']->dayMinutes1 !== 0) array_unshift($res,['interval' => new HourInterval(0,$res[0]['interval']->dayMinutes1), 'count' => 0]);
        if ($res[count($res)-1]['interval']->dayMinutes2 !== 60*24) array_push($res,['interval' => new HourInterval($res[count($res)-1]['interval']->dayMinutes2,60*24), 'count' => 0]);
        return $res;
    }
}
?>