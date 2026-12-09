@javascript @native-popover
Feature: Native popovers
  Scenario: Share opens and closes without submitting a form
    Given I am on the homepage
    When I press "Share"
    Then the popover "shareModal" should be open
    When I press "Close"
    Then the popover "shareModal" should be closed

  Scenario: Cancel closes a required collection form without validation
    Given I am on the homepage
    When I press "New collection"
    Then the popover "newModal" should be open
    When I cancel the popover "newModal"
    Then the popover "newModal" should be closed

  Scenario: Escape dismisses a popover
    Given I am on the homepage
    When I press "Edit"
    Then the popover "editModal" should be open
    When I press Escape
    Then the popover "editModal" should be closed

  Scenario: Deletion confirmation can be cancelled without deleting
    Given I am on the homepage
    When I press "Edit"
    And I press "Delete this collection"
    Then the popover "deleteCollection" should be open
    When I cancel the popover "deleteCollection"
    Then the popover "deleteCollection" should be closed
    And the popover "editModal" should be open

  Scenario: Clicking outside dismisses a popover
    Given I am on the homepage
    When I press "Share"
    Then the popover "shareModal" should be open
    When I click outside the popovers
    Then the popover "shareModal" should be closed

  Scenario: The mobile collections menu uses native controls
    Given I am on the homepage
    And the browser viewport is 390 by 844
    When I press "Collections"
    Then the popover "mobileMenu" should be open
    When I press "Share"
    Then the popover "shareModal" should be open
    When I press "Close"
    Then the popover "shareModal" should be closed
    And the popover "mobileMenu" should be open
    When I press "Close menu"
    Then the popover "mobileMenu" should be closed

  Scenario: Confirmation submits only the selected secret's form
    Given I am on the homepage
    When I press "New collection"
    And I fill in the popover "newModal" input "name" with "Popover checks"
    And I press "Create"
    And I follow "Secrets"
    And I fill in the "secrets-editor" input "key" with "FIRST_KEY"
    And I fill in the "secrets-editor" input "value" with "first-placeholder-value"
    And I press "Add secret"
    And I fill in the "secrets-editor" input "key" with "SECOND_KEY"
    And I fill in the "secrets-editor" input "value" with "second-placeholder-value"
    And I press "Add secret"
    And I press "Delete" in the "secrets-editor" row containing "SECOND_KEY"
    Then the popover "deleteSecret1" should be open
    When I confirm the popover "deleteSecret1"
    Then I should see "FIRST_KEY" in the "secrets-editor"
    And I should not see "SECOND_KEY"

  Scenario: A read-only warning is visible without opening a dialog
    Given I am on the homepage
    When I view an unauthorised action warning
    Then I should see "You're trying to make changes to a collection you don't own."
