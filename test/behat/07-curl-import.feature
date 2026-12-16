@javascript @curl-import
Feature: Import a cURL command into the request editor
  @curl-import-native
  Scenario: Import replaces an existing request and persists editable fields
    Given I am on the homepage
    And I load a request saved before cURL support
    When I open the raw HTTP panel
    And I choose raw HTTP format "curl"
    And I press "Import from cURL command"
    Then the popover "curlImport" should be open
    And I should see "Type / paste your cURL command"
    When I paste the following cURL command:
      """
      curl 'https://example.com/api/imported?q=two%20words' \
        -X PATCH -H 'Content-Type: application/json' \
        -H "Authorization: Bearer ${TOKEN}" --data-raw '{"horse":true}'
      """
    And I press "OK"
    Then the "request-editor" input "method" should contain "PATCH"
    And the "request-editor" input "endpoint" should contain "https://example.com/api/imported"
    And only raw HTTP format "curl" should be visible
    And the popover "curlImport" should be closed
    And I should not see "Completed in"
    When I choose raw HTTP format "message"
    Then the request raw message should be:
      """
      PATCH /api/imported?q=two+words HTTP/1.1
      Host: example.com
      Content-Type: application/json
      Authorization: Bearer {{TOKEN}}

      {"horse":true}
      """
    When I follow "legacy"
    And I open the raw HTTP panel
    Then the "request-editor" input "method" should contain "PATCH"
    And the request raw message should be:
      """
      PATCH /api/imported?q=two+words HTTP/1.1
      Host: example.com
      Content-Type: application/json
      Authorization: Bearer {{TOKEN}}

      {"horse":true}
      """

    When I press "Send request"
    Then I should see "Completed in"
    And I should see "Method: PATCH"
    And I should see "Path: /api/imported"
    And I should see "Request body: {\"horse\":true}"

  @curl-import-native
  Scenario: Cancel closes an empty required form without changing the request
    Given I am on the homepage
    And I load a request saved before cURL support
    When I open the raw HTTP panel
    And I choose raw HTTP format "curl"
    And I press "Import from cURL command"
    And I press "OK"
    Then the popover "curlImport" should be open
    When I cancel the popover "curlImport"
    Then the popover "curlImport" should be closed
    And the "request-editor" input "method" should contain "GET"
    And the "request-editor" input "endpoint" should contain "https://example.com"

  Scenario: Invalid input preserves the saved request and pasted command for correction
    Given I am on the homepage
    And I load a request saved before cURL support
    When I open the raw HTTP panel
    And I choose raw HTTP format "curl"
    And I press "Import from cURL command"
    And I paste the following cURL command:
      """
      curl https://example.com/replaced --request DELETE --data-binary @/etc/passwd
      """
    And I press "OK"
    Then I should see "File reads cannot be imported"
    And only raw HTTP format "curl" should be visible
    And the "request-editor" input "method" should contain "GET"
    And the "request-editor" input "endpoint" should contain "https://example.com"
    When I press "Import from cURL command"
    Then the pasted cURL command should still contain "@/etc/passwd"
    When I paste the following cURL command:
      """
      curl -X DELETE https://example.com/corrected
      """
    And I press "OK"
    Then the "request-editor" input "method" should contain "DELETE"
    And the "request-editor" input "endpoint" should contain "https://example.com/corrected"

  Scenario: Importing a new request creates it without requiring editor fields
    Given I am on the homepage
    When I open the raw HTTP panel
    And I choose raw HTTP format "curl"
    And I press "Import from cURL command"
    And I paste the following cURL command:
      """
      curl https://example.com/new -F 'name=Horse' -F 'empty='
      """
    And I press "OK"
    Then the "request-editor" input "method" should contain "POST"
    And the "request-editor" input "endpoint" should contain "https://example.com/new"
    And I should see "Multipart" in the "request-editor"

  Scenario: Read-only visitors cannot import even by submitting the form directly
    Given I am on the homepage
    And I load a request saved before cURL support
    When I view this request without its owner cookie
    And I submit an unauthorised cURL import
    Then the "request-editor" input "method" should contain "GET"
    And the "request-editor" input "endpoint" should contain "https://example.com"
