@mod @mod_flexbook
Feature: Every Flexbook page renders
  In order to trust that a change has not broken a page outright
  As a developer
  I need each of the plugin's routes to be opened by a test

  # These are deliberately thin. Nothing here tests behaviour -- that belongs in PHPUnit, and the
  # logic these pages drive is already covered there. What no other test does is execute the pages
  # at all, so a fatal, a missing template or an unresolvable string in any of these routes was
  # invisible to the whole suite.
  #
  # Each scenario asserts an element that only its own route renders, not just the activity name.
  # The name appears in the breadcrumb and the page title on every one of these pages, so asserting
  # it would pass on a page whose body had failed to render entirely.

  Background:
    # embed.php resolves an interaction's handler through the enabled content types. Pinning the one
    # this feature needs keeps the scenarios independent of whatever the site was left configured
    # with -- the unset case now falls back to every installed type, but "every installed type"
    # still varies between a CI leg and a long-lived stack.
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

  # The editor draws its list in JavaScript, and only the interactions {flexbook}.sequence names, so
  # this also proves the generator places what it creates where the editor looks for it.
  @javascript
  Scenario: A teacher opens the interaction editor
    Given I am on the "Test flexbook" "mod_flexbook > Interactions" page logged in as "teacher1"
    Then I should see "First page" in the "#annotation-list" "css_element"

  # Not a route test. A row the sequence does not name used to be dropped from the editor list, the
  # only page that can edit or delete it. The first page is the control: the list did render.
  @javascript
  Scenario: The interaction editor lists an interaction its sequence does not name
    Given the following "mod_flexbook > interactions" exist:
      | flexbook      | title       |
      | Test flexbook | Second page |
    And the "Second page" interaction of the "Test flexbook" flexbook is out of its sequence
    When I am on the "Test flexbook" "mod_flexbook > Interactions" page logged in as "teacher1"
    Then I should see "First page" in the "#annotation-list" "css_element"
    And I should see "Second page" in the "#annotation-list" "css_element"

  # The table is drawn by JavaScript once its data has answered, so this needs a browser.
  @javascript
  Scenario: A teacher opens the completion report
    Given I am on the "Test flexbook" "mod_flexbook > Report" page logged in as "teacher1"
    Then "#toolbar" "css_element" should exist
    # The table stays invisible until its data request has answered and DataTables has drawn it.
    And I wait until "#completiontable:not(.invisible)" "css_element" exists
    And I should see "Student One" in the "#completiontable" "css_element"

  # Above the limit the table draws each page from mod_flexbook_get_report_page, so it needs a browser too.
  @javascript
  Scenario: A report above the learner limit pages on the server instead of loading every learner
    Given the following config values are set as admin:
      | reportmaxlearners | 1 | mod_interactivevideo |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | student2 | Student   | Two      | student2@example.com |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student2 | C1     | student |
    When I am on the "Test flexbook" "mod_flexbook > Report" page logged in as "teacher1"
    Then I should see "loads one page at a time"
    And I wait until "#completiontable:not(.invisible)" "css_element" exists
    And I should see "Student One" in the "#completiontable" "css_element"
    And I should see "Student Two" in the "#completiontable" "css_element"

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

  Scenario: A shared link survives the login redirect with its display options intact
    # Not a route test. view.php settles its own page URL before require_login() so that an embed
    # key never reaches $SESSION->wantsurl, and qualified_me() answers from $PAGE->url once one is
    # set -- so doing that unconditionally silently truncated the return URL of every logged-out
    # visitor, and a link shared to one page of a book came back pointing at its start. The login
    # page reached below is the control: without it this would pass on a visit that was never
    # redirected at all.
    Given I am on the "Test flexbook" "mod_flexbook > View with options" page
    And I should see "Log in"
    When I set the field "Username" to "student1"
    And I set the field "Password" to "student1"
    And I press "Log in"
    Then the url should match "/mod/flexbook/view\.php\?.*t=42.*dm=1"

  Scenario: An interaction renders on its own
    Given I am on the "Test flexbook > First page" "mod_flexbook > Embed" page logged in as "student1"
    Then "#fb-embed-fullscreen" "css_element" should exist
