@report @report_workshopdownload @mod_workshop @accessibility
Feature: Download all submissions of a workshop
  In order to read, mark or check submissions offline
  As a teacher
  I need to download every workshop submission in one zip with the author names

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Terry     | Teacher  |
      | marker1  | Mona      | Marker   |
      | marker2  | Max       | Nogroup  |
      | student1 | Amira     | Benali   |
      | student2 | Tom       | Hart     |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | marker1  | C1     | teacher        |
      | marker2  | C1     | teacher        |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
    And the following "groups" exist:
      | name    | course | idnumber |
      | Group A | C1     | GA       |
      | Group B | C1     | GB       |
    And the following "group members" exist:
      | user     | group |
      | marker1  | GA    |
      | student1 | GA    |
      | student2 | GB    |
    And the following "activities" exist:
      | activity | name         | course | idnumber | groupmode |
      | workshop | Peer essays  | C1     | ws1      | 1         |
      | workshop | Lab reports  | C1     | ws2      | 0         |
    And I am on the "Peer essays" "workshop activity" page logged in as teacher1
    And I change phase in workshop "Peer essays" to "Submission phase"
    And I log out
    And I am on the "Peer essays" "workshop activity" page logged in as student1
    And I add a submission in workshop "Peer essays" as:
      | Title              | Water cycle      |
      | Submission content | How rain forms.  |
    And I log out
    And I am on the "Peer essays" "workshop activity" page logged in as student2
    And I add a submission in workshop "Peer essays" as:
      | Title              | Rivers           |
      | Submission content | Where rivers go. |
    And I log out

  @javascript
  Scenario: Teacher downloads every submission from the workshop
    Given I am on the "Peer essays" "workshop activity" page logged in as teacher1
    When I navigate to "Download submissions" in current page administration
    Then I should see "Submissions: 2. Files: 0."
    And following "Download zip" should download between "500" and "20000" bytes
    And the page should meet accessibility standards

  Scenario: A teacher in separate groups only gets their group
    Given I am on the "Peer essays" "workshop activity" page logged in as marker1
    When I navigate to "Download submissions" in current page administration
    Then I should see "Submissions: 1. Files: 0."

  Scenario: A teacher in no group gets nothing in separate groups
    Given I am on the "Peer essays" "workshop activity" page logged in as marker2
    When I navigate to "Download submissions" in current page administration
    Then I should see "You are not in a group"
    And "Download zip" "link" should not exist

  Scenario: An empty workshop says so instead of offering a zip
    Given I am on the "Lab reports" "workshop activity" page logged in as teacher1
    When I navigate to "Download submissions" in current page administration
    Then I should see "No submissions yet"
    And "Download zip" "link" should not exist

  Scenario: Students cannot download submissions
    When I am on the "Peer essays" "workshop activity" page logged in as student1
    Then "Download submissions" "link" should not exist in current page administration
