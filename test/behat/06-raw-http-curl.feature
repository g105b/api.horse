@javascript @raw-http
Feature: Raw HTTP message and cURL views
  Scenario: A saved request switches between complete representations without navigation
    Given I am on the homepage
    And I follow "Secrets"
    And I fill in the "secrets-editor" input "key" with "API_KEY"
    And I fill in the "secrets-editor" input "value" with "private-token"
    And I press "Add secret"
    And I fill in the "secrets-editor" input "key" with "PASSWORD"
    And I fill in the "secrets-editor" input "value" with "private-password"
    And I press "Add secret"
    And I follow "New request"
    And I fill in the "request-editor" input "name" with "Curl view coverage"
    And I fill in the "request-editor" input "method" with "POST"
    And I fill in the "request-editor" input "endpoint" with "https://example.com/api/things?q=two+words"
    And I submit the form
    When I press "New header" in the request editor "header"
    And I fill in row 1 of the request editor "header" input "key" with "Authorization"
    And I fill in row 1 of the request editor "header" input "value" with "Bearer {{API_KEY}}"
    And I submit the form
    And I fill in the request editor "body" input "body-type" with "json"
    And I press "Set body type" in the request editor "body"
    And I fill in the request editor "body" input "body-raw" with '{"password":"{{PASSWORD}}"}'
    And I submit the form
    When I open the raw HTTP panel
    Then I should see "Raw HTTP message / cURL"
    And only raw HTTP format "message" should be visible
    And the raw HTTP controls should have balanced spacing
    When I choose raw HTTP format "curl"
    Then only raw HTTP format "curl" should be visible
    And the cURL output should be:
      """
      curl --location \
        --request 'POST' \
        --url 'https://example.com/api/things?q=two%20words' \
        --header 'Authorization: Bearer '"${API_KEY}"'' \
        --header 'Content-type: application/json' \
        --data-raw '{"password":"'"${PASSWORD}"'"}'
      """
    And the cURL command should reproduce the request
    When I choose raw HTTP format "message"
    Then only raw HTTP format "message" should be visible
    And the request raw message should be:
      """
      POST /api/things?q=two+words HTTP/1.1
      Host: example.com
      Authorization: Bearer {{API_KEY}}
      Content-type: application/json

      {"password":"{{PASSWORD}}"}
      """

  Scenario: An incomplete saved request gives useful output in both views
    Given I am on the homepage
    And I fill in the "request-editor" input "name" with "Incomplete curl coverage"
    And I submit the form
    When I open the raw HTTP panel
    Then only raw HTTP format "message" should be visible
    And the request raw message should be:
      """
      INCOMPLETE
      """
    When I choose raw HTTP format "curl"
    Then only raw HTTP format "curl" should be visible
    And the cURL output should be:
      """
      INCOMPLETE
      """

  @raw-http-native
  Scenario: Legacy requests work for owners and read-only visitors without page scripts
    Given I am on the homepage
    And I load a request saved before cURL support
    When I open the raw HTTP panel
    Then only raw HTTP format "message" should be visible
    And the request raw message should be:
      """
      GET / HTTP/1.1
      Host: example.com
      """
    When I choose raw HTTP format "curl"
    Then only raw HTTP format "curl" should be visible
    And the cURL output should be:
      """
      curl --location \
        --request 'GET' \
        --url 'https://example.com'
      """
    When I choose raw HTTP format "message"
    Then only raw HTTP format "message" should be visible
    When I view this request without its owner cookie
    And I open the raw HTTP panel
    Then only raw HTTP format "message" should be visible
    When I choose raw HTTP format "curl"
    Then only raw HTTP format "curl" should be visible
    And the cURL output should be:
      """
      curl --location \
        --request 'GET' \
        --url 'https://example.com'
      """
