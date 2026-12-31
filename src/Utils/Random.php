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
namespace LDLib\Utils;

class Random {
    public static function rand(int $min=0, int $max=100, bool $secure=true):int {
        $rand = new \Random\Randomizer($secure ? new \Random\Engine\Secure() : new \Random\Engine\Xoshiro256StarStar());
        return $rand->getInt($min,$max);
    }

    public static function frand(float $min=0, float $max=1, bool $secure=true, \Random\IntervalBoundary $boundary=\Random\IntervalBoundary::ClosedOpen):float {
        $rand = new \Random\Randomizer($secure ? new \Random\Engine\Secure() : new \Random\Engine\Xoshiro256StarStar());
        return $rand->getFloat($min,$max,$boundary);
    }

    public static function pickRandomArrayKey(array $a, bool $secure=true) {
        $rand = new \Random\Randomizer($secure ? new \Random\Engine\Secure() : new \Random\Engine\Xoshiro256StarStar());
        return $rand->pickArrayKeys($a,1)[0];
    }
    public static function pickRandomArrayKeys(array $a, int $num, bool $secure=true) {
        $rand = new \Random\Randomizer($secure ? new \Random\Engine\Secure() : new \Random\Engine\Xoshiro256StarStar());
        return $rand->pickArrayKeys($a,$num);
    }
    public static function pickRandomArrayValue(array $a, bool $secure=true) { return $a[self::rand(0,count($a)-1,$secure)]; }
    public static function pickRandomArrayValues(array $a, int $num, bool $secure=true) {
        $rand = new \Random\Randomizer($secure ? new \Random\Engine\Secure() : new \Random\Engine\Xoshiro256StarStar());
        $keys = $rand->pickArrayKeys($a,$num);
        $res = [];
        foreach ($keys as $k) $res[] = $a[$k];
        return $res;
    }
}

class WeightedCollection {
    public $items = [];
    public bool $dirtyProbs = false;
    public bool $dirtyOrder = false;

    public function __construct() { }

    public function addItem(mixed $v, float $weight=1) {
        $this->items[] = [ 'value' => $v, 'weight' => $weight, 'mod' => 0 ];
        $this->dirtyProbs = $this->dirtyOrder = true;
    }

    public function addModToItem(mixed $v, float $mod) {
        $kItem = $this->getItemKey($v);
        $this->items[$kItem]['mod'] += $mod;
        $this->dirtyProbs = $this->dirtyOrder = true;
    }

    public function addWeightToItem(mixed $v, float $weight) {
        $kItem = $this->getItemKey($v);
        $this->items[$kItem]['weight'] += $weight;
        $this->dirtyProbs = $this->dirtyOrder = true;
    }
    public function setItemWeight(mixed $v, float $weight) {
        $kItem = $this->getItemKey($v);
        $this->items[$kItem]['weight'] = $weight;
        $this->dirtyProbs = $this->dirtyOrder = true;
    }

    public function getProbability(mixed $v) {
        if ($this->dirtyProbs) $this->updateProbabilities();
        return $this->getItem($v)['p'];
    }

    private function getItemKey(mixed $v) {
        return array_find_key($this->items,fn($item) => $item['value'] === $v);
    }
    public function getItem(mixed $v) {
        return array_find($this->items,fn($item) => $item['value'] === $v);
    }

    public function getItems() {
        if ($this->dirtyProbs) $this->updateProbabilities();
        if ($this->dirtyOrder) $this->updateOrder();
        return $this->items;
    }

    public function getRandomItem() {
        if ($this->dirtyOrder) $this->updateOrder();

        $pickedItem = $this->items[0];
        $v = Random::frand();
        $cumul = 0;
        foreach ($this->items as $item) {
            $cumul += $item['p'];
            if ($cumul > $v) { $pickedItem = $item; break; } 
        }

        return ['pickedItem' => $pickedItem, 'n' => $v];
    }

    public function clone() {
        $wc = new WeightedCollection();
        foreach ($this->items as $item) $wc->addItem($item['value'],$item['weight']); 
        return $wc;
    }

    private function updateProbabilities() {
        $total = array_reduce($this->items,fn($v,$item) => $v+$item['weight']+$item['weight']*max($item['mod'],-1));
        $remaining = 1;
        foreach ($this->items as $k => &$item) {
            if ($k === array_key_last($this->items)) $item['p'] = $remaining;
            else {
                $item['p'] = ($item['weight']+$item['weight']*max($item['mod'],-1))/$total;
                $remaining -= $item['p'];
            }
        }
        $this->dirtyProbs = false;
    }

    private function updateOrder() {
        if ($this->dirtyProbs) $this->updateProbabilities();
        usort($this->items,function($a,$b) {
            if ($a['p'] > $b['p']) return 1;
            if ($a['p'] < $b['p']) return -1;
            return 0;
        });
    }
}
?>