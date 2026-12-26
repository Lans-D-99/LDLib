<?php
namespace LDLib\Utils\Math;

class Math {
    public static function normalize(float|int $v, float|int $min, float|int $max) {
        if ($max == $min) return 0;
        return ($v-$min)/($max-$min);
    }

    public static function normalizeRange(float|int $v, float|int $oldMin, float|int $oldMax, float|int $newMin, float|int $newMax) {
        if ($oldMax == $oldMin) return $newMin;
        return $newMin + (($v-$oldMin)/($oldMax-$oldMin))*($newMax-$newMin);
    }

    public static function clamp(float|int $v, float|int $min, float|int $max) {
        return max($min,min($v,$max));
    }
}
?>