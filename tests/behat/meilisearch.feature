@search @search_meilisearch @core_search
Feature: Moodle global search runs on Meilisearch
  In order to find course content fast
  As a user
  I need Moodle's search box to search a Meilisearch index

  Scenario: An administrator sets the server
    Given I log in as "admin"
    When I visit "/admin/settings.php?section=searchmeilisearch"
    And I set the following fields to these values:
      | Server URL | http://search.school.example:7700 |
      | Index name | school_one                        |
    And I press "Save changes"
    Then the field "Server URL" matches value "http://search.school.example:7700"
    And the field "Index name" matches value "school_one"

  @javascript
  Scenario: A forum post is indexed and found from the search box
    Given Meilisearch is the global search engine
    And the following "courses" exist:
      | fullname | shortname |
      | Biology  | BIO       |
    And the following "users" exist:
      | username | firstname | lastname |
      | student1 | Student   | 1        |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | BIO    | student |
    And the following "activities" exist:
      | activity | name      | course |
      | forum    | Questions | BIO    |
    And the following "mod_forum > discussions" exist:
      | user     | forum     | name                    | message                                 |
      | student1 | Questions | Photosynthesis at night | Do plants photosynthesise in the dark? |
    And I run the scheduled task "\core\task\search_index_task"
    And Meilisearch has processed the index
    When I log in as "student1"
    And I search for "photosynthesise" using the header global search box
    Then I should see "Photosynthesis at night"
    And the Meilisearch test index is removed
