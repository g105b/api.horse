<?php
use Behat\Behat\Tester\Exception\PendingException;
use Behat\Gherkin\Node\PyStringNode;
use Behat\Mink\Element\NodeElement;
use Behat\Mink\Exception\ExpectationException;
use Behat\MinkExtension\Context\MinkContext;
use function PHPUnit\Framework\assertEquals;

class FeatureContext extends MinkContext {
	/** @Then the account popover should be beneath its square button */
	public function accountPopoverPosition():void {
		$geometry = $this->getSession()->evaluateScript(<<<'JS'
			(() => {
				const button = document.getElementById("accountButton").getBoundingClientRect();
				const popover = document.getElementById("accountPopover").getBoundingClientRect();
				return Math.abs(button.width - button.height) < 2
					&& popover.top >= button.bottom && popover.top < button.bottom + 25;
			})()
			JS);
		assertEquals(true, $geometry);
	}

	/** @Then the account button should be square and match its neighbours */
	public function accountButtonSize():void {
		$this->getSession()->wait(5000, "document.fonts.status === 'loaded'");
		$geometry = $this->getSession()->evaluateScript(<<<'JS'
			(() => [...document.querySelectorAll('.top-actions > button')].map(button => {
				const rect = button.getBoundingClientRect();
				const style = getComputedStyle(button);
				const before = getComputedStyle(button, '::before');
				return { label: button.textContent.trim(), width: rect.width, height: rect.height,
					lineHeight: style.lineHeight, fontSize: style.fontSize,
					padding: style.padding, beforeWidth: before.width, beforeHeight: before.height };
			}))()
			JS);
		$account = array_pop($geometry);
		foreach($geometry as $button) {
			if($button["height"] > 0) {
				\PHPUnit\Framework\Assert::assertEqualsWithDelta($button["height"], $account["height"], 0.05, json_encode([$account, $button]));
			}
		}
		\PHPUnit\Framework\Assert::assertEqualsWithDelta($account["height"], $account["width"], 0.05, json_encode($account));
	}

	/** @Given I authenticate as a test account */
	public function authenticateTestAccount():void {
		// Seed the Authwave session locally; no test login endpoint is exposed by the app.
		$id = $this->getSession()->getCookie("GT");
		// PHP 8.6 warns while loading the upstream handler about PHP 9's future
		// create_sid() requirement. Limit suppression to that vendor class load.
		@class_exists(\GT\Session\FileHandler::class);
		$handler = new \GT\Session\FileHandler();
		$handler->open(sys_get_temp_dir() . "/phpgt/session", "GT");
		$store = unserialize($handler->read($id));
		$store->set(\Authwave\SessionData::class, new \Authwave\SessionData(
			data: new \Authwave\ResponseData\UserResponseData("behat-user", \Authwave\Authenticator::FAKE_EMAIL),
		));
		$handler->write($id, serialize($store));
		$this->getSession()->visit($this->locatePath("/request/"));
	}

	/** @Then the popover :id should be :state */
	public function assertPopoverState(string $id, string $state):void {
		$encodedId = json_encode($id);
		$isOpen = $this->getSession()->evaluateScript(
			"document.getElementById($encodedId).matches(':popover-open')",
		);
		assertEquals($state === "open", $isOpen);
		if(getenv("BEHAT_CHROME_SCRIPT_ENABLED") === "false") {
			assertEquals(false, $this->getSession()->evaluateScript(
				"document.querySelector('#flux-style') !== null",
			));
		}
	}

	/** @When I press Escape */
	public function pressEscape():void {
		$body = $this->getSession()->getPage()->find("css", "body");
		$body->keyDown(27);
		$body->keyUp(27);
	}

	/** @When I click outside the popovers */
	public function clickOutsidePopovers():void {
		$this->getSession()->getPage()->find("css", "global-header h1")->click();
	}

	/** @Given the browser viewport is :width by :height */
	public function resizeViewport(int $width, int $height):void {
		$this->getSession()->resizeWindow($width, $height);
	}

	/** @When I cancel the popover :id */
	public function cancelPopover(string $id):void {
		$this->getSession()->getPage()->find("css", "#$id")
			->findButton("Cancel")->click();
	}

	/** @Given I fill in the popover :id input :name with :value */
	public function fillPopoverInput(string $id, string $name, string $value):void {
		$this->getSession()->getPage()->find("css", "#$id [name='$name']")
			->setValue($value);
	}

	/** @When I confirm the popover :id */
	public function confirmPopover(string $id):void {
		$this->getSession()->getPage()->find("css", "#$id")
			->findButton("Confirm")->click();
		$this->waitForFlux();
	}

	/** @When I view an unauthorised action warning */
	public function viewUnauthorisedWarning():void {
		$this->getSession()->visit($this->getSession()->getCurrentUrl() . "?unauthorised=1");
	}

	/** @Then the :component input :inputName should contain :value */
	public function theInputShouldContain(string $componentName, string $inputName, string $value):void {
		$component = $this->getSession()->getPage()->find("css", $componentName);
		if(!$component) {
			throw new ExpectationException(
				"Could not find component '$componentName'.",
				$this->getSession()->getDriver()
			);
		}

		$field = $component->find("css", "[name='$inputName']:not([type='hidden'])");
		if(!$field) {
			throw new ExpectationException(
				"Could not find input '$inputName' in '$componentName'.",
				$this->getSession()->getDriver()
			);
		}

		assertEquals($value, $field->getValue());
	}

	/** @Given I fill in the :component input :inputName with :value */
	public function iFillInTheInputWith(string $componentName, string $inputName, string $value):void {
		$this->flushActiveFluxAutoSave();

		$component = $this->getSession()->getPage()->find("css", $componentName);
		if(!$component) {
			throw new ExpectationException(
				"Could not find component '$componentName'.",
				$this->getSession()->getDriver()
			);
		}

		$field = $component->find("css", "[name='$inputName']:not([type='hidden'])");
		if(!$field) {
			throw new ExpectationException(
				"Could not find input '$inputName' in '$componentName'.",
				$this->getSession()->getDriver()
			);
		}

		$field->click();
		$field->setValue($value);
		$this->focusElement($field);
	}

	/** @Given I fill in the request editor :editorName input :inputName with :value */
	public function iFillInTheRequestEditorInputWith(
		string $editorName,
		string $inputName,
		string $value,
	):void {
		$this->flushActiveFluxAutoSave();

		$editor = $this->getRequestEditor($editorName);
		$this->openElement($editor);

		$field = $editor->find("css", "[name='$inputName']");
		if(!$field) {
			throw new ExpectationException(
				"Could not find input '$inputName' in request editor '$editorName'.",
				$this->getSession()->getDriver()
			);
		}

		$field->click();
		$field->setValue($value);
		$this->focusElement($field);
	}

	/** @When I press :button in the request editor :editorName */
	public function iPressInTheRequestEditor(string $button, string $editorName):void {
		$this->flushActiveFluxAutoSave();

		$editor = $this->getRequestEditor($editorName);
		$this->openElement($editor);

		$buttonElement = $editor->findButton($button);
		if(!$buttonElement) {
			throw new ExpectationException(
				"Could not find button '$button' in request editor '$editorName'.",
				$this->getSession()->getDriver()
			);
		}

		$buttonElement->click();
		$this->waitForFlux();
	}

	/** @Given I fill in row :rowNumber of the request editor :editorName input :inputName with :value */
	public function iFillInRowOfTheRequestEditorInputWith(
		int $rowNumber,
		string $editorName,
		string $inputName,
		string $value,
	):void {
		$this->flushActiveFluxAutoSave();

		$row = $this->getRequestEditorRow($editorName, $rowNumber);
		$field = $row->find("css", "[name='$inputName']");
		if(!$field) {
			throw new ExpectationException(
				"Could not find input '$inputName' in row $rowNumber of request editor '$editorName'.",
				$this->getSession()->getDriver()
			);
		}

		$field->click();
		$field->setValue($value);
		$this->focusElement($field);
	}

	/** @When I press :button in row :rowNumber of the request editor :editorName */
	public function iPressInRowOfTheRequestEditor(
		string $button,
		int $rowNumber,
		string $editorName,
	):void {
		$this->flushActiveFluxAutoSave();

		$row = $this->getRequestEditorRow($editorName, $rowNumber);
		$buttonElement = $row->findButton($button);
		if(!$buttonElement) {
			throw new ExpectationException(
				"Could not find button '$button' in row $rowNumber of request editor '$editorName'.",
				$this->getSession()->getDriver()
			);
		}

		$buttonElement->click();
		$this->waitForFlux();
	}

	/** @When I press :button in the :componentName row containing :text */
	public function iPressInTheRowContaining(
		string $button,
		string $componentName,
		string $text,
	):void {
		$this->flushActiveFluxAutoSave();

		$component = $this->getSession()->getPage()->find("css", $componentName);
		if(!$component) {
			throw new ExpectationException(
				"Could not find component '$componentName'.",
				$this->getSession()->getDriver()
			);
		}

		foreach($component->findAll("css", "li") as $row) {
			if(!str_contains($row->getText(), $text)) {
				continue;
			}

			$buttonElement = $row->findButton($button);
			if(!$buttonElement) {
				throw new ExpectationException(
					"Could not find button '$button' in '$componentName' row containing '$text'.",
					$this->getSession()->getDriver()
				);
			}

			$buttonElement->click();
			$this->waitForFlux();
			return;
		}

		throw new ExpectationException(
			"Could not find '$componentName' row containing '$text'.",
			$this->getSession()->getDriver()
		);
	}

	public function pressButton($button):void {
		$this->flushActiveFluxAutoSave();

		$button = $this->fixStepArgument($button);
		$this->getSession()->getPage()->pressButton($button);
		$this->waitForFlux();
	}

	/** @Then I should see :content in the :componentName */
	public function iShouldSeeInThe(string $content, string $componentName):void {
		$this->assertSession()->elementTextContains("css", $componentName, $content);
	}

	/** @Then I should see the secret :key with value :value */
	public function iShouldSeeTheSecretWithValue(string $key, string $value):void {
		$component = $this->getSession()->getPage()->find("css", "secrets-editor");
		if(!$component) {
			throw new ExpectationException(
				"Could not find component 'secrets-editor'.",
				$this->getSession()->getDriver()
			);
		}

		foreach($component->findAll("css", "ul.kvp > li") as $row) {
			if(str_contains($row->getText(), $key)
			&& str_contains($row->getText(), $value)) {
				return;
			}
		}

		throw new ExpectationException(
			"Could not find secret '$key' with value '$value'.",
			$this->getSession()->getDriver()
		);
	}

	/** @Given I load a request saved before cURL support */
	public function loadLegacyRequest():void {
		$path = parse_url($this->getSession()->getCurrentUrl(), PHP_URL_PATH);
		assertEquals(1, preg_match('~^/request/([A-Za-z0-9-]+)/([A-Za-z0-9-]+)/~', $path, $matches));
		$directory = dirname(__DIR__, 3) . "/data/$matches[1]/request/$matches[2]/legacy";
		mkdir($directory, recursive: true);
		// Fixed old payload: no constructor or new default fields are involved.
		file_put_contents("$directory/request.dat", 'O:25:"App\\Request\\RequestEntity":3:{s:2:"id";s:6:"legacy";s:6:"method";s:3:"GET";s:8:"endpoint";s:19:"https://example.com";}');
		$this->getSession()->visit($this->locatePath("/request/$matches[1]/$matches[2]/legacy/"));
	}

	/** @When I view this request without its owner cookie */
	public function viewPublicRequest():void {
		$url = $this->getSession()->getCurrentUrl();
		$this->getSession()->setCookie("GT", null);
		$this->getSession()->visit($url);
		assertEquals(true, $this->getSession()->getPage()->find("css", "request-editor [name='method']")->hasAttribute("disabled"));
	}

	/** @When I submit an unauthorised cURL import */
	public function submitUnauthorisedCurlImport():void {
		// Use the visitor's valid CSRF token so this reaches the authorization check.
		$token = $this->getSession()->getPage()->find("css", "#curlImport [name='csrf-token']")->getValue();
		$cookie = $this->getSession()->getCookie("GT");
		$process = proc_open(["curl", "--silent", "--show-error", "--max-time", "5",
			"--output", "/dev/null", "--write-out", "%{http_code}",
			"--cookie", "GT=$cookie", "--data-urlencode", "csrf-token=$token",
			"--data-urlencode", "__component=request-editor", "--data-urlencode", "do=curl-import",
			"--data-urlencode", "curl-command=curl -X DELETE https://example.com/unauthorised",
			$this->getSession()->getCurrentUrl()],
			[["pipe", "r"], ["pipe", "w"], ["pipe", "w"]], $pipes);
		fclose($pipes[0]);
		$status = stream_get_contents($pipes[1]);
		$error = stream_get_contents($pipes[2]);
		fclose($pipes[1]);
		fclose($pipes[2]);
		assertEquals(0, proc_close($process), $error);
		assertEquals("303", $status);
		$this->getSession()->visit($this->getSession()->getCurrentUrl());
		$button = $this->getSession()->getPage()->findButton("Import from cURL command");
		assertEquals(true, $button->hasAttribute("disabled"));
	}

	/** @When I paste the following cURL command: */
	public function pasteCurlCommand(PyStringNode $command):void {
		$this->getSession()->getPage()->find("css", "#curlImport [name='curl-command']")
			->setValue($command->getRaw());
	}

	/** @Then the pasted cURL command should still contain :text */
	public function assertPastedCurlCommand(string $text):void {
		\PHPUnit\Framework\Assert::assertStringContainsString($text,
			$this->getSession()->getPage()->find("css", "#curlImport [name='curl-command']")->getValue(),
		);
	}

	/** @When I open the raw HTTP panel */
	public function openRawHttpPanel():void {
		$panel = $this->getSession()->getPage()->find("css", "request-editor .message-format")->getParent();
		if(!$panel->hasAttribute("open")) {
			$panel->find("css", "summary")->click();
		}
	}

	/** @When I choose raw HTTP format :format */
	public function chooseRawHttpFormat(string $format):void {
		$url = $this->getSession()->getCurrentUrl();
		$this->getSession()->getPage()->find("css", "input[name='message-format'][value='$format']")->click();
		assertEquals($url, $this->getSession()->getCurrentUrl(), "Switching format must not navigate");
	}

	/** @Then only raw HTTP format :format should be visible */
	public function assertRawHttpFormat(string $format):void {
		foreach(["message", "curl"] as $name) {
			$page = $this->getSession()->getPage();
			$field = $page->find("css", "request-editor textarea[name='$name']");
			assertEquals($name === $format, $field->isVisible(), "$name visibility");
			assertEquals(true, $field->hasAttribute("readonly"), "Output must be read only");
			assertEquals($name === $format, $page->find("css", "input[name='message-format'][value='$name']")->isChecked());
		}
	}

	/** @Then the cURL output should be: */
	public function assertCurlOutput(PyStringNode $expected):void {
		$field = $this->getSession()->getPage()->find("css", "request-editor textarea[name='curl']");
		assertEquals($expected->getRaw(), $field->getValue());
	}

	/** @Then the cURL command should reproduce the request */
	public function reproduceCurlRequest():void {
		$command = $this->getSession()->getPage()->find("css", "request-editor textarea[name='curl']")->getValue();
		// Route only the fixture host to the local HTTP server, just as FetchHandler does.
		$command = str_replace("https://example.com/api/things", getenv("BEHAT_FAKE_SERVER_URL") . "/curl-redirect", $command);
		$process = proc_open(["/bin/bash", "--noprofile", "--norc", "-c", $command],
			[["pipe", "r"], ["pipe", "w"], ["pipe", "w"]], $pipes,
			env_vars: ["API_KEY" => "private-token", "PASSWORD" => "private-password"]);
		fclose($pipes[0]);
		$output = stream_get_contents($pipes[1]);
		$error = stream_get_contents($pipes[2]);
		fclose($pipes[1]);
		fclose($pipes[2]);
		assertEquals(0, proc_close($process), $error);
		foreach(["Method: POST", "Path: /api/things", "Query: q=two%20words", "Authorization: Bearer private-token", 'Request body: {"password":"private-password"}'] as $expected) {
			\PHPUnit\Framework\Assert::assertStringContainsString($expected, $output);
		}
		\PHPUnit\Framework\Assert::assertStringNotContainsString("private-token", $this->getSession()->getPage()->getContent());
		\PHPUnit\Framework\Assert::assertStringNotContainsString("private-password", $this->getSession()->getPage()->getContent());
	}

	/** @Then the raw HTTP controls should have balanced spacing */
	public function assertRawHttpSpacing():void {
		$result = $this->getSession()->evaluateScript(<<<'JS'
			(() => {
				const group = document.querySelector('request-editor .message-format');
				const style = getComputedStyle(group);
				const labels = [...group.querySelectorAll('label')].map(el => el.getBoundingClientRect());
				return parseFloat(style.marginBlockStart) > 0
					&& style.marginBlockStart === style.marginBlockEnd
					&& labels[1].left > labels[0].right;
			})()
			JS);
		assertEquals(true, $result, "Expected equal vertical margins and separated radio labels");
	}

	/** @Then the request raw message should be: */
	public function theRequestRawMessageShouldBe(PyStringNode $expected):void {
		$field = $this->getSession()
			->getPage()
			->find("css", "request-editor textarea[name='message']");
		if(!$field) {
			throw new ExpectationException(
				"Could not find the raw request message textarea.",
				$this->getSession()->getDriver()
			);
		}

		assertEquals(
			$this->normaliseMultilineText($expected->getRaw()),
			$this->normaliseMultilineText($field->getValue()),
		);
	}

	/** @Given I submit the form */
	public function iSubmitTheForm():void {
		$result = $this->getSession()->evaluateScript(<<<'JS'
			(function() {
				const element = document.activeElement;
				if(!element) {
					return {
						submitted: false,
						message: "There is no focused element.",
					};
				}

				const form = element.form || element.closest("form");
				if(!form) {
					return {
						submitted: false,
						message: "The focused element is not inside a form.",
					};
				}

				if(form.fluxObj?.autoSave && form.querySelector('button[data-flux="autosave"]')) {
					element.blur();
					return {
						submitted: true,
						waitForFlux: true,
					};
				}

				const button = form.querySelector("button");
				if(button) {
					button.click();
					return { submitted: true };
				}

				return {
					submitted: false,
					message: "The focused element's form does not contain a button.",
				};
			})()
			JS);

		if(!$result["submitted"]) {
			throw new ExpectationException(
				$result["message"],
				$this->getSession()->getDriver()
			);
		}

		if($result["waitForFlux"] ?? false) {
			$this->waitForFlux();
		}
	}

	private function flushActiveFluxAutoSave():void {
		$result = $this->getSession()->evaluateScript(<<<'JS'
			(function() {
				const element = document.activeElement;
				const form = element?.form || element?.closest?.("form");
				if(form?.fluxObj?.autoSave && form.querySelector('button[data-flux="autosave"]')) {
					element.blur();
					return true;
				}

				return false;
			})()
			JS);

		if($result) {
			$this->waitForFlux();
		}
	}

	private function waitForFlux():void {
		$this->getSession()->wait(5000, "document.querySelector('.flux-form-waiting') === null");
	}

	private function focusElement(NodeElement $element):void {
		$xpath = json_encode($element->getXpath());
		$this->getSession()->executeScript(<<<JS
			(function() {
				const element = document.evaluate(
					$xpath,
					document,
					null,
					XPathResult.FIRST_ORDERED_NODE_TYPE,
					null
				).singleNodeValue;
				if(element) {
					element.focus();
				}
			})()
			JS);
	}

	private function openElement(NodeElement $element):void {
		$xpath = json_encode($element->getXpath());
		$this->getSession()->executeScript(<<<JS
			(function() {
				const element = document.evaluate(
					$xpath,
					document,
					null,
					XPathResult.FIRST_ORDERED_NODE_TYPE,
					null
				).singleNodeValue;
				if(element) {
					element.open = true;
				}
			})()
			JS);
	}

	private function getRequestEditor(string $editorName):NodeElement {
		$editor = $this->getSession()
			->getPage()
			->find("css", "request-editor [data-editor='$editorName']");
		if(!$editor) {
			throw new ExpectationException(
				"Could not find request editor '$editorName'.",
				$this->getSession()->getDriver()
			);
		}

		return $editor;
	}

	private function getRequestEditorRow(
		string $editorName,
		int $rowNumber,
	):NodeElement {
		$editor = $this->getRequestEditor($editorName);
		$this->openElement($editor);

		$rowList = array_values(array_filter(
			$editor->findAll("css", "ul.multiple > li"),
			fn(NodeElement $row) => $row->isVisible(),
		));
		$row = $rowList[$rowNumber - 1] ?? null;
		if(!$row) {
			throw new ExpectationException(
				"Could not find row $rowNumber in request editor '$editorName'.",
				$this->getSession()->getDriver()
			);
		}

		return $row;
	}

	private function normaliseMultilineText(string $text):string {
		$text = str_replace("\r\n", "\n", $text);
		return trim($text);
	}

	/** @When I press the theme toggle */
	public function iPressTheThemeToggle():void {
		$button = $this->getSession()->getPage()->find("css", "[data-theme-toggle]");
		if(!$button) {
			throw new ExpectationException(
				"Could not find the theme toggle button.",
				$this->getSession()->getDriver()
			);
		}

		$button->press();
	}

	/** @Then the colour scheme override should be :mode */
	public function theColourSchemeOverrideShouldBe(string $mode):void {
		$mode = $this->fixStepArgument($mode);
		$result = $this->getSession()->evaluateScript(<<<'JS'
			document.documentElement.dataset.theme || "system"
			JS
		);

		assertEquals($mode, $result);
	}

	/** @Then the colour scheme override should be visually distinct from system */
	public function theColourSchemeOverrideShouldBeVisuallyDistinctFromSystem():void {
		$result = $this->getSession()->evaluateScript(<<<'JS'
			(() => {
				const systemTheme = window.matchMedia("(prefers-color-scheme: dark)").matches
					? "dark"
					: "light";
				return {
					actual: document.documentElement.dataset.theme || "system",
					expected: systemTheme === "light" ? "dark" : "light",
				};
			})()
			JS);

		assertEquals($result["expected"], $result["actual"]);
	}

	/** @Then the colour scheme override should visually match system */
	public function theColourSchemeOverrideShouldVisuallyMatchSystem():void {
		$result = $this->getSession()->evaluateScript(<<<'JS'
			(() => {
				const systemTheme = window.matchMedia("(prefers-color-scheme: dark)").matches
					? "dark"
					: "light";
				return {
					actual: document.documentElement.dataset.theme || "system",
					expected: systemTheme,
				};
			})()
			JS);

		assertEquals($result["expected"], $result["actual"]);
	}
}
