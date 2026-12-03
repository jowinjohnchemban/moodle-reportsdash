@local @local_reportsdash @javascript
Feature: Dashboards from templates, pre-built reports and scheduled emails
  In order to get a dashboard without writing SQL
  As an administrator
  I need to start from a template, add pre-built reports and email the dashboard

  Background:
    Given the following "courses" exist:
      | fullname | shortname | enablecompletion |
      | Course 1 | C1        | 1                |
    And the following "users" exist:
      | username | firstname | lastname |
      | student1 | Sam       | Student  |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |

  Scenario: Create a site dashboard from a template
    Given I log in as "admin"
    And I visit "/local/reportsdash/index.php"
    And I press "New from template or file"
    And I set the following fields to these values:
      | Template   | Site overview |
    And I press "Create"
    Then I should see "Dashboard created"
    And I should see "Daily active users (average)"
    And I should see "Completion rate (%)"
    And I should not see "This widget could not be loaded"

  Scenario: Someone outside a dashboard's audience gets a plain message, not an error
    Given I log in as "admin"
    And I visit "/local/reportsdash/index.php"
    And I press "New from template or file"
    And I set the following fields to these values:
      | Template   | Site overview |
    And I press "Create"
    And I log out
    And I log in as "student1"
    # The only dashboard on this test site, and it is not shared with anyone yet.
    When I visit "/local/reportsdash/view.php?id=1"
    Then I should see "This dashboard is not shared with you"
    And I should not see "Site overview"
    And "Continue" "button" should exist

  Scenario: Pre-built reports are ready to use and need no SQL
    Given I log in as "admin"
    And I visit "/local/reportsdash/index.php"
    Then I should see "Courses overview"
    And I should see "Learner progress"
    And I press "New pre-built report source"
    And I set the following fields to these values:
      | Pre-built report | Course completion |
    And I press "Save changes"
    Then I should see "C1" in the "generaltable" "table"

  Scenario: Schedule a dashboard email
    Given I log in as "admin"
    And I visit "/local/reportsdash/index.php"
    And I press "New from template or file"
    And I set the following fields to these values:
      | Template   | Site overview |
      | Name       | Weekly report |
    And I press "Create"
    And I visit "/local/reportsdash/index.php"
    And I click on "Scheduled emails" "link" in the "Weekly report" "table_row"
    And I press "New scheduled email"
    And I set the following fields to these values:
      | Frequency       | Weekly |
      | Day of the week | Friday |
    And I press "Save changes"
    Then I should see "Weekly" in the "generaltable" "table"
    And I should see "Admin User" in the "generaltable" "table"
