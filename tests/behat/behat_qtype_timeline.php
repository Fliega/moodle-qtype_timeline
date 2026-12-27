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

use Behat\Mink\Exception\ExpectationException;

/**
 * Behat steps for the timeline question type.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_qtype_timeline extends behat_base {
    /**
     * XPath of a card on the canvas or in the bank.
     *
     * @param string $title Card title.
     * @return string
     */
    private function card_xpath(string $title): string {
        return "//*[@data-card][.//*[contains(@class, 'qtype_timeline-cardtitle')]"
            . "[normalize-space(.) = " . behat_context_helper::escape($title) . "]]";
    }

    /**
     * Presses keys on a card. Keys are separated by commas, "right*3" repeats a key, "shift+left" adds Shift
     * and "ctrl+shift+z" adds both modifiers.
     *
     * @When /^I press "(?P<keys>[^"]*)" on the timeline card "(?P<title>[^"]*)"$/
     * @param string $keys Keys: enter, left, right, up, down, delete, escape or a character.
     * @param string $title Card title.
     */
    public function i_press_on_the_timeline_card(string $keys, string $title): void {
        $named = [
            'enter' => behat_keys::ENTER, 'left' => behat_keys::ARROW_LEFT, 'right' => behat_keys::ARROW_RIGHT,
            'up' => behat_keys::ARROW_UP, 'down' => behat_keys::ARROW_DOWN, 'delete' => behat_keys::DELETE,
            'escape' => behat_keys::ESCAPE,
        ];
        $this->execute_js_on_node(
            $this->find('xpath', $this->card_xpath($title)),
            '{{ELEMENT}}.scrollIntoView({block: "center"}); {{ELEMENT}}.focus();'
        );
        foreach (explode(',', $keys) as $part) {
            [$key, $count] = explode('*', trim($part)) + [1 => 1];
            $modifiers = [];
            foreach (['ctrl+' => behat_keys::CONTROL, 'shift+' => behat_keys::SHIFT] as $prefix => $modifier) {
                if (str_starts_with($key, $prefix)) {
                    $modifiers[] = $modifier;
                    $key = substr($key, strlen($prefix));
                }
            }
            $key = $named[$key] ?? $key;
            for ($i = 0; $i < (int)$count; $i++) {
                // Modifier keys are released at the end of each call.
                self::type_keys($this->getSession(), array_merge($modifiers, [$key]));
            }
        }
    }

    /**
     * Checks the accessible description of a card.
     *
     * @Then /^the timeline card "(?P<title>[^"]*)" should be described as "(?P<text>[^"]*)"$/
     * @param string $title Card title.
     * @param string $text Text the description has to contain.
     */
    public function the_timeline_card_should_be_described_as(string $title, string $text): void {
        $this->spin(function () use ($title, $text) {
            $label = (string)$this->find('xpath', $this->card_xpath($title))->getAttribute('aria-label');
            if (!str_contains($label, $text)) {
                throw new ExpectationException("The card is described as '{$label}'.", $this->getSession());
            }
            return true;
        });
    }

    /**
     * Drags a card with the mouse to the middle of the canvas or back to the bank.
     *
     * @When /^I drag the timeline card "(?P<title>[^"]*)" to the (?P<area>canvas|bank)$/
     * @param string $title Card title.
     * @param string $area Target area.
     */
    public function i_drag_the_timeline_card_to(string $title, string $area): void {
        $this->execute('behat_general::i_drag_and_i_drop_it_in', [
            $this->card_xpath($title),
            'xpath_element',
            '[data-region="' . ($area === 'canvas' ? 'viewport' : 'bank') . '"]',
            'css_element',
        ]);
    }

    /**
     * Taps the visible part of the timeline canvas, near its top, as a finger would after choosing a card.
     *
     * @When /^I tap the timeline canvas$/
     */
    public function i_tap_the_timeline_canvas(): void {
        $this->execute_script(<<<'JS'
            (() => {
                const viewport = document.querySelector('[data-region="viewport"]');
                viewport.scrollIntoView({block: 'start'});
                const rect = viewport.getBoundingClientRect();
                const x = rect.left + rect.width / 2;
                const y = Math.max(rect.top, 0) + 80;
                document.elementFromPoint(x, y).dispatchEvent(new MouseEvent('click', {
                    bubbles: true, cancelable: true, clientX: x, clientY: y, view: window,
                }));
            })();
            JS);
    }

    /**
     * Opens the form for a new timeline question in a question category.
     *
     * @Given /^I start a new timeline question in the "(?P<category>[^"]*)" question category$/
     * @param string $category Category name.
     */
    public function i_start_a_new_timeline_question(string $category): void {
        global $DB;
        $record = $DB->get_record('question_categories', ['name' => $category], '*', MUST_EXIST);
        $context = context::instance_by_id((int)$record->contextid);
        $params = ['category' => $record->id, 'qtype' => 'timeline'];
        if ($context->contextlevel == CONTEXT_MODULE) {
            $params['cmid'] = $context->instanceid;
        } else {
            $params['courseid'] = $context->get_course_context()->instanceid;
        }
        $this->execute('behat_general::i_visit', [new moodle_url('/question/bank/editquestion/question.php', $params)]);
    }

    /**
     * Ends the session of the person, as a timeout does, while the page stays open.
     *
     * @When /^the session behind the timeline form ends$/
     */
    public function the_session_ends(): void {
        global $CFG;
        $this->getSession()->setCookie('MoodleSession' . $CFG->sessioncookie, null);
    }

    /**
     * Gives every card a picture of its own in the text and in the feedback. The width in pixels is the number of the card.
     *
     * @Given /^the cards of the timeline question "(?P<name>[^"]*)" have pictures$/
     * @param string $name Name of the question.
     */
    public function the_cards_of_the_timeline_question_have_pictures(string $name): void {
        global $DB;
        $questionid = $DB->get_field('question', 'id', ['name' => $name, 'qtype' => 'timeline'], MUST_EXIST);
        $contextid = question_bank::load_question($questionid)->contextid;
        foreach ($DB->get_records('qtype_timeline_nodes', ['questionid' => $questionid]) as $node) {
            $image = imagecreatetruecolor((int)$node->sortorder, 1);
            ob_start();
            imagepng($image);
            $png = ob_get_clean();
            $html = '<p><img src="@@PLUGINFILE@@/picture.png" alt="Picture ' . s($node->title) . '"></p>';
            $DB->update_record('qtype_timeline_nodes', (object)['id' => $node->id, 'content' => $html, 'feedback' => $html]);
            foreach (['nodecontent', 'nodefeedback'] as $area) {
                get_file_storage()->create_file_from_string([
                    'contextid' => $contextid, 'component' => 'qtype_timeline', 'filearea' => $area,
                    'itemid' => $node->id, 'filepath' => '/', 'filename' => 'picture.png',
                ], $png);
            }
        }
        question_bank::notify_question_edited($questionid);
    }

    /**
     * Checks that a number of pictures was delivered, and that each one belongs to its card.
     *
     * @Then /^"(?P<count>\d+)" pictures of the timeline question "(?P<name>[^"]*)" should be loaded in "(?P<selector>[^"]*)"$/
     * @param string $count Number of pictures.
     * @param string $name Name of the question.
     * @param string $selector CSS selector of the region.
     */
    public function pictures_of_the_timeline_question_should_be_loaded(string $count, string $name, string $selector): void {
        global $DB;
        $questionid = $DB->get_field('question', 'id', ['name' => $name, 'qtype' => 'timeline'], MUST_EXIST);
        $widths = [];
        foreach ($DB->get_records('qtype_timeline_nodes', ['questionid' => $questionid]) as $node) {
            $widths['Picture ' . $node->title] = (int)$node->sortorder;
        }
        $this->spin(function () use ($count, $widths, $selector) {
            $found = (array)$this->evaluate_script('Array.from(document.querySelectorAll('
                . json_encode($selector . ' img[src*="/qtype_timeline/"]') . ')).map(image => [image.alt, image.naturalWidth])');
            $right = array_filter($found, fn(array $image): bool => ($widths[$image[0]] ?? -1) === (int)$image[1]);
            if (count($found) !== (int)$count || count($right) !== (int)$count) {
                throw new ExpectationException('Pictures and their widths: ' . json_encode($found), $this->getSession());
            }
            return true;
        });
    }
}
