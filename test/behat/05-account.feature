@javascript @native-popover
Feature: Account and saved requests
  Scenario: Anonymous users can open and dismiss the account popover
    Given I am on the homepage
    And the browser viewport is 1440 by 1000
    When I press "Account"
    Then the account button should be square and match its neighbours
    And the popover "accountPopover" should be open
    And the account popover should be beneath its square button
    And I should see "You are currently not logged in" in the "#accountPopover"
    And I should see "To save your requests, you need to log in" in the "#accountPopover"
    When I press Escape
    Then the popover "accountPopover" should be closed

  Scenario: Login saves anonymous requests and logout starts a fresh session
    Given I am on the homepage
    And the browser viewport is 1440 by 1000
    And I fill in the "request-editor" input "endpoint" with "https://example.com/saved-account-request"
    And I fill in the "request-editor" input "name" with "Saved account request"
    And I submit the form
    When I authenticate as a test account
    And I press "Account"
    Then I should see "You are currently logged in" in the "#accountPopover"
    And I should see "fakelogin@authwave.com" in the "#accountPopover"
    When I press Escape
    Then I should see "Saved account request" in the "request-sidebar"
    When I press "Account"
    And I press "Log out"
    And I press "Account"
    Then I should see "You are currently not logged in" in the "#accountPopover"
    When I press Escape
    And I authenticate as a test account
    Then I should see "Saved account request" in the "request-sidebar"

  Scenario: The account popover opens beneath its button on mobile
    Given I am on the homepage
    And the browser viewport is 390 by 844
    When I press "Collections"
    And I press "Account"
    Then the account button should be square and match its neighbours
    And the popover "accountPopover" should be open
    And the account popover should be beneath its square button
