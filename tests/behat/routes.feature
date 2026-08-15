@mod @mod_flexbook
Feature: Every Flexbook page renders
  In order to trust that a change has not broken a page outright
  As a developer
  I need each of the plugin's routes to be opened by a test

  # These are deliberately thin. Nothing here tests behaviour -- that belongs in PHPUnit, and the
  # logic these pages drive is already covered there. What no other test does is execute the pages
  # at all, so a fatal, a missing template or an unresolvable string in any of the five routes was
  # invisible to the whole suite.
  #
  # Each scenario asserts an element that only its own route renders, not just the activity name.
  # The name appears in the breadcrumb and the page title on every one of these pages, so asserting
  # it would pass on a page whose body had failed to render entirely.

  Background:
    # embed.php resolves an interaction's handler through util::get_all_activitytypes(), which reads
    # this setting and -- unlike settings.php -- does not fall back to the installed list when it is
    # unset. A fresh install has it written by admin_apply_default_settings(), an older site may not,
    # so the scenario states the precondition instead of inheriting whatever the site was left in.
    Given the following config values are set as admin:
      | enablecontenttypes | ivplugin_richtext | mod_flexbook |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | One      | teacher1@example.com |
      | student1 | Student   | One      | student1@example.com |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity | name          | intro              | course | idnumber  |
      | flexbook | Test flexbook | A flexbook to read | C1     | flexbook1 |
    And the following "mod_flexbook > interactions" exist:
      | flexbook      | title      |
      | Test flexbook | First page |

  Scenario: A teacher opens the player
    Given I am on the "Test flexbook" "mod_flexbook > View" page logged in as "teacher1"
    Then "#interactivevideo-container" "css_element" should exist
    And I should see "Test flexbook"

  Scenario: A student opens the player
    Given I am on the "Test flexbook" "mod_flexbook > View" page logged in as "student1"
    Then "#interactivevideo-container" "css_element" should exist

  Scenario: A teacher opens the completion report
    Given I am on the "Test flexbook" "mod_flexbook > Report" page logged in as "teacher1"
    Then "#toolbar" "css_element" should exist

  Scenario: The activity list shows the course's flexbooks
    Given I am on the "C1" "mod_flexbook > Index" page logged in as "teacher1"
    Then I should see "Test flexbook"
    And "a[href*='/mod/flexbook/view.php']" "css_element" should exist

  Scenario: A teacher opens the course defaults page
    Given I am on the "C1" "mod_flexbook > Manage" page logged in as "teacher1"
    Then I should see "Interaction defaults"

  Scenario: An embed key the server refuses does not answer with an error page
    # Found by driving the real Moodle App: it caches the HTML a key was minted into and reloads
    # it, so the second visit presents a key the first visit already spent. That used to raise
    # "Invalid key" as a exception page. Any refusal must instead fall through to require_login(),
    # which a learner can act on -- this scenario reaches the route logged out, so what it proves
    # is the fall-through, whichever check did the refusing.
    Given I am on the "Test flexbook > notarealkeyatall" "mod_flexbook > Iframe" page
    Then I should not see "Invalid key"
    And I should see "Log in"

  Scenario: An interaction renders on its own
    Given I am on the "Test flexbook > First page" "mod_flexbook > Embed" page logged in as "student1"
    Then "#fb-embed-fullscreen" "css_element" should exist
