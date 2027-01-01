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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../../lib/behat/behat_base.php');

/**
 * Steps for study design questions.
 *
 * @package    qtype_studylab
 * @category   test
 * @author     Fliega (http://fliega.com)
 * @copyright  2026 Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_qtype_studylab extends behat_base {
    /**
     * Opens the same page in a window beside this one. Unlike a tab, both windows stay visible.
     *
     * @When I open the study design question in a window beside this one
     */
    public function open_window_beside(): void {
        $this->execute_script("window.open(window.location.href, 'beside', 'width=1000,height=1200')");
        $this->getSession()->switchToWindow('beside');
        $this->wait_for_pending_js();
    }

    /**
     * Goes to the second window again.
     *
     * @When I go on in the window beside this one
     */
    public function go_on_in_window_beside(): void {
        $this->getSession()->switchToWindow('beside');
    }

    /**
     * Goes back to the first window. Chrome without a screen does not tell the page that it has the focus.
     *
     * @When I go back to the first window with the study design question
     */
    public function go_back_to_first_window(): void {
        $this->getSession()->switchToWindow(null);
        $this->execute_script("window.dispatchEvent(new Event('focus'))");
    }
}
