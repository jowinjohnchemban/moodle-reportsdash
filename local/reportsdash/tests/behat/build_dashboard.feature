@local @local_reportsdash @javascript
Feature: Build a dashboard from an SQL source
  In order to share figures with my users
  As an administrator
  I need to write a query, put it on a dashboard as a chart and choose who sees it

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
      | Course 2 | C2        |
    And the following "users" exist:
      | username |
      | student1 |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |

  Scenario: Create a source, a dashboard and a chart; a student can view but not edit
    Given I log in as "admin"
    And I visit "/local/reportsdash/index.php"
    And I press "New SQL source"
    And I set the following fields to these values:
      | Name      | Courses                                                                      |
      | SQL query | SELECT shortname, 1 AS n FROM {course} WHERE id <> %%SITEID%% ORDER BY shortname |
    And I press "Save changes"
    Then I should see "C1" in the "generaltable" "table"
    And I should see "C2" in the "generaltable" "table"

    And I visit "/local/reportsdash/index.php"
    And I press "New dashboard"
    And I set the following fields to these values:
      | Name          | Overview                                |
      | audiencetype  | Everyone who can see the page it is on |
    And I press "Save changes"
    And I follow "Add widget"
    And I set the following fields to these values:
      | Title       | Courses chart |
      | Widget type | Chart         |
      | Data source | Courses       |
      | Dimension   | shortname     |
      | Values      | n:sum         |
    And I press "Save changes"
    Then I should see "Courses chart"
    And I should not see "This widget could not be loaded"
    And I log out

    And I log in as "student1"
    And I visit "/local/reportsdash/index.php"
    And I follow "Overview"
    Then I should see "Courses chart"
    And I should not see "Add widget"
    And I should not see "Edit dashboard"

  Scenario: Unsafe SQL is refused
    Given I log in as "admin"
    And I visit "/local/reportsdash/edit_source.php"
    And I set the following fields to these values:
      | Name      | Bad                |
      | SQL query | DELETE FROM {user} |
    And I press "Save changes"
    Then I should see "The query must start with SELECT or WITH."
