<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

declare(strict_types=1);

namespace qtype_studylab\local;

use qtype_studylab\local\engine\dataset;
use qtype_studylab\local\engine\reference;
use qtype_studylab\local\engine\simulator;
use qtype_studylab\local\stats\result;

/**
 * A study a student ran: plan, data and results.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class study {
    /** @var int Seconds to wait for another request that computes the same reference results. */
    private const TIMEOUT = 30;

    /** @var dataset|null Data, made when first needed. */
    private ?dataset $data = null;

    /**
     * Create a study.
     *
     * @param array $definition Definition.
     * @param array $plan Complete plan.
     * @param string $seed Seed of the attempt and number of the run.
     */
    public function __construct(
        /** @var array Definition. */
        public readonly array $definition,
        /** @var array Complete plan. */
        public readonly array $plan,
        /** @var string Seed of the attempt and number of the run. */
        public readonly string $seed
    ) {
    }

    /**
     * Data of the study.
     *
     * @return dataset
     */
    public function data(): dataset {
        return $this->data ??= (new simulator($this->definition, $this->plan, $this->seed))->run();
    }

    /**
     * Do a comparison.
     *
     * @param array|null $analysis Clean analysis.
     * @return result|null Null if there is no analysis or the data have no variation.
     */
    public function analyse(?array $analysis): ?result {
        return $analysis === null ? null : analysis::run($this->definition, $analysis, $this->data());
    }

    /**
     * What every plan of a question leads to on average.
     *
     * @param array $definition Definition.
     * @return array Result of {@see reference::compute()}.
     */
    public static function reference(array $definition): array {
        $model = definition::model($definition);
        $key = sha1(simulator::VERSION . json_encode($model));
        $cache = \cache::make('qtype_studylab', 'reference');
        $found = $cache->get($key);
        if ($found !== false) {
            return $found;
        }
        // A whole class can finish at the same moment; one request computes, the others wait for it. Without a lock, each computes.
        $lock = \core\lock\lock_config::get_lock_factory('qtype_studylab')->get_lock($key, self::TIMEOUT);
        try {
            $found = $cache->get($key);
            if ($found === false) {
                $found = reference::compute($definition);
                $cache->set($key, $found);
            }
            return $found;
        } finally {
            if ($lock) {
                $lock->release();
            }
        }
    }
}
