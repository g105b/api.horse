<?php
use App\Http\FetchHandler;
use App\Http\BrowserRequest;
use App\Http\BrowserResponse;
use App\Http\FetchException;
use App\Http\RateLimiter;
use App\Request\BodyEntityForm;
use App\Request\BodyEntityMultipart;
use App\Request\BodyEntityRaw;
use App\Request\BodyEntityUrlEncoded;
use App\Request\CurlCommandImporter;
use App\Request\PrivateRequestRepository;
use App\Request\RequestEntity;
use App\Request\RequestRepository;
use App\Request\SecretRepository;
use App\Response\ResponseRepository;
use App\UnauthorisedUri;
use Gt\Dom\Element;
use Gt\Dom\HTMLDocument;
use Gt\Dom\NodeList;
use Gt\DomTemplate\Binder;
use Gt\Http\Response;
use Gt\Http\ServerInfo;
use Gt\Http\Uri;
use Gt\Input\Input;
use Gt\Ulid\Ulid;
use Gt\Session\Session;

function go(
	Input $input,
	HTMLDocument $document,
	Element $element,
	Binder $binder,
	?RequestEntity $requestEntity,
	RequestRepository $requestRepository,
):void {
	$binder->bindData($requestEntity);
	$localHelp = $element->querySelector('[data-local-help]');
	if($localHelp) {
		$localHelp->hidden = !$requestEntity?->endpoint
			|| !(new BrowserRequest())->isRequired($requestEntity->getFetchableUri());
	}

	if(!$requestEntity) {
		$element->querySelector("form.delete")->remove();
	}
	elseif(!$requestRepository instanceof PrivateRequestRepository) {
		$element->querySelector("form.delete")?->remove();
		foreach($element->querySelectorAll("input, select, textarea, button") as $control) {
			if($control->getAttribute("name") !== "message-format") {
				$control->setAttribute("disabled", "");
			}
		}
	}

	$element->querySelectorAll("[autofocus]")->forEach(function(Element $el) {
		$el->autofocus = false;
	});

	if($input->getString("format") === "curl" || $input->getString("do") === "curl-import") {
		$element->querySelector('[name="message-format"][value="message"]')->removeAttribute("checked");
		$element->querySelector('[name="message-format"][value="curl"]')->setAttribute("checked", "");
		$element->querySelector('[data-editor="raw-http"]')->open = true;
	}

// TODO: Extract this functionality into a UI class:
	if($editorName = $input->getString("editor")) {
		$editor = $document->querySelector("[data-editor='$editorName']");
		$editor->open = true;

		$editorAction = $input->getString("editor-action");
		if($editorAction === "new") {
			if($multiple = $editor->querySelector(".multiple")) {
				/** @var NodeList<Element> $liList */
				$liList = $multiple->querySelectorAll("li");
				if($lastLi = $liList[count($liList) - 1]) {
					$lastLi->querySelector("label input")->autofocus = true;
				}
			}
		}
	}
}

function do_curl_import(
	Input $input,
	Element $element,
	RequestRepository $requestRepository,
	?RequestEntity $requestEntity,
	Response $response,
	Uri $uri,
):void {
	if(!$requestRepository instanceof PrivateRequestRepository) {
		$response->redirect(new UnauthorisedUri($uri, __FUNCTION__));
		return;
	}
	$command = $input->getString("curl-command") ?? "";
	try {
		$imported = new CurlCommandImporter()->parse($command, $requestEntity?->id ?? "import");
	}
	catch(InvalidArgumentException $exception) {
		$error = $element->querySelector("[data-curl-import-error]");
		$error->textContent = $exception->getMessage();
		$error->hidden = false;
		$element->querySelector('[name="curl-command"]')->textContent = $command;
		return;
	}
	if(!$requestEntity) {
		$requestEntity = $requestRepository->create();
		$imported = $imported->with(["id" => $requestEntity->id]);
	}
	$imported->name = $requestEntity->name;
	$requestRepository->update($imported);
	$response->redirect("../$imported->id/?editor=raw-http&format=curl");
}

function do_delete(
	RequestRepository $requestRepository,
	RequestEntity $requestEntity,
	Response $response,
	Uri $uri,
):void {
	if(!$requestRepository instanceof PrivateRequestRepository) {
		$response->redirect(new UnauthorisedUri($uri, __FUNCTION__));
	}
	/** @var PrivateRequestRepository $requestRepository */

	$requestRepository->delete($requestEntity);
	$response->redirect("../");
}

function do_duplicate(
	RequestRepository $requestRepository,
	RequestEntity $requestEntity,
	Response $response,
	Uri $uri,
):void {
	if(!$requestRepository instanceof PrivateRequestRepository) {
		$response->redirect(new UnauthorisedUri($uri, __FUNCTION__));
	}
	/** @var PrivateRequestRepository $requestRepository */

	$baseName = $requestEntity->name ?: $requestEntity->id;
	$copyName = "$baseName (copy)";
	$copyNumber = 2;
	$existingNameList = array_map(
		fn(RequestEntity $request) => $request->name ?: $request->id,
		$requestRepository->retrieveAll(),
	);

	while(in_array($copyName, $existingNameList, true)) {
		$copyName = "$baseName (copy $copyNumber)";
		$copyNumber++;
	}

	/** @var RequestEntity $duplicate */
	$duplicate = unserialize(serialize($requestEntity));
	$duplicateId = $requestRepository->create($copyName)->id;
	$duplicate = $duplicate->with(["id" => $duplicateId]);
	$duplicate->name = $copyName;

	$requestRepository->update($duplicate);
	$response->redirect("../$duplicate->id/");
}

function do_update(
	Input $input,
	Response $response,
	RequestRepository $requestRepository,
	?RequestEntity $requestEntity,
	Uri $uri,
):void {
	if(!$requestRepository instanceof PrivateRequestRepository) {
		$response->redirect(new UnauthorisedUri($uri, __FUNCTION__));
	}
	/** @var PrivateRequestRepository $requestRepository */

	$entityName = $input->getString("name");
	if(!$requestEntity) {
		$requestEntity = $requestRepository->create($entityName ?: null);
	}

	$urlSuffix = "";

	if($endpointString = $input->getString("endpoint")) {
		if(!str_contains($endpointString, "//")) {
			$endpointString = "http://$endpointString";
		}
	}

	if($queryString = parse_url($endpointString, PHP_URL_QUERY)) {
		$endpointString = strtok($endpointString, "?");
		parse_str($queryString, $queryParts);
		if($queryParts) {
			$urlSuffix = "?editor=query-string-parameter";
		}

		foreach($queryParts as $key => $value) {
			$requestEntity->addQueryParameter($key, $value);
		}
	}

	$requestEntity->name = $entityName;
	$requestEntity->method = $input->getString("method");
	$requestEntity->endpoint = $endpointString;

	$requestRepository->update($requestEntity);
	$response->redirect("../$requestEntity->id/$urlSuffix");
}

function do_new_query_parameter(
	Response $response,
	RequestRepository $requestRepository,
	?RequestEntity $requestEntity,
	Uri $uri,
):void {
	if(!$requestRepository instanceof PrivateRequestRepository) {
		$response->redirect(new UnauthorisedUri($uri, __FUNCTION__));
	}
	/** @var PrivateRequestRepository $requestRepository */

	if(!$requestEntity) {
		$requestEntity = $requestRepository->create();
	}

	$requestEntity->addQueryParameter();
	$requestRepository->update($requestEntity);
	$response->redirect("../$requestEntity->id/?editor=query-string-parameter&editor-action=new");
}

function do_save_query_parameter(
	Input $input,
	Response $response,
	RequestRepository $requestRepository,
	RequestEntity $requestEntity,
	Uri $uri,
):void {
	if(!$requestRepository instanceof PrivateRequestRepository) {
		$response->redirect(new UnauthorisedUri($uri, __FUNCTION__));
	}
	/** @var PrivateRequestRepository $requestRepository */

	$queryParameterEntity = $requestEntity->getQueryStringParameterById($input->getString("id"));
	$queryParameterEntity->key = $input->getString("key");
	$queryParameterEntity->value = $input->getString("value");
	$requestRepository->update($requestEntity);
	$response->redirect("../$requestEntity->id/?editor=query-string-parameter");
}

function do_delete_query_parameter(
	Input $input,
	Response $response,
	RequestRepository $requestRepository,
	RequestEntity $requestEntity,
	Uri $uri,
):void {
	if(!$requestRepository instanceof PrivateRequestRepository) {
		$response->redirect(new UnauthorisedUri($uri, __FUNCTION__));
	}
	/** @var PrivateRequestRepository $requestRepository */

	$queryParameterEntity = $requestEntity->getQueryStringParameterById($input->getString("id"));
	$requestEntity->deleteQueryParameterEntity($queryParameterEntity);
	$requestRepository->update($requestEntity);
	$response->redirect("../$requestEntity->id/?editor=query-string-parameter");
}

function do_new_header(
	Response $response,
	RequestRepository $requestRepository,
	?RequestEntity $requestEntity,
	Uri $uri,
):void {
	if(!$requestRepository instanceof PrivateRequestRepository) {
		$response->redirect(new UnauthorisedUri($uri, __FUNCTION__));
	}
	/** @var PrivateRequestRepository $requestRepository */

	if(!$requestEntity) {
		$requestEntity = $requestRepository->create();
	}

	$requestEntity->addHeader();
	$requestRepository->update($requestEntity);
	$response->redirect("../$requestEntity->id/?editor=header&editor-action=new");
}

function do_save_header(
	Input $input,
	Response $response,
	RequestRepository $requestRepository,
	RequestEntity $requestEntity,
	Uri $uri,
):void {
	if(!$requestRepository instanceof PrivateRequestRepository) {
		$response->redirect(new UnauthorisedUri($uri, __FUNCTION__));
	}
	/** @var PrivateRequestRepository $requestRepository */

	$key = $input->getString("key");
	$value = $input->getString("value");

	$headerEntity = $requestEntity->getHeaderById($input->getString("id"));
	$headerEntity->key = $key;
	$headerEntity->value = $value;
	if(strtolower($key) === "content-type") {
		$requestEntity->inferredContentType = false;
	}
	$requestRepository->update($requestEntity);
	$response->redirect("../$requestEntity->id/?editor=header");
}

function do_delete_header(
	Input $input,
	Response $response,
	RequestRepository $requestRepository,
	RequestEntity $requestEntity,
	Uri $uri,
):void {
	if(!$requestRepository instanceof PrivateRequestRepository) {
		$response->redirect(new UnauthorisedUri($uri, __FUNCTION__));
	}
	/** @var PrivateRequestRepository $requestRepository */

	$headerEntity = $requestEntity->getHeaderById($input->getString("id"));
	$requestEntity->deleteHeaderEntity($headerEntity);
	$requestRepository->update($requestEntity);
	$response->redirect("../$requestEntity->id/?editor=header");
}

function do_set_body_type(
	Input $input,
	Response $response,
	RequestRepository $requestRepository,
	?RequestEntity $requestEntity,
	Uri $uri,
):void {
	if(!$requestRepository instanceof PrivateRequestRepository) {
		$response->redirect(new UnauthorisedUri($uri, __FUNCTION__));
	}
	/** @var PrivateRequestRepository $requestRepository */

	if(!$requestEntity) {
		$requestEntity = $requestRepository->create();
	}

	$type = $input->getString("body-type");
	$id = new Ulid("body");
	$bodyEntity = match($type) {
		default => null,
		"form-multipart" => new BodyEntityMultipart($id),
		"form-url" => new BodyEntityUrlEncoded($id),
		"text", "json", "xml" => new BodyEntityRaw($id, $type),
	};

	if($requestEntity->body instanceof BodyEntityForm
	&& $bodyEntity instanceof BodyEntityForm) {
		foreach($requestEntity->body->parameters as $existingParameter) {
			$bodyEntity->addBodyParameter(
				$existingParameter->key,
				$existingParameter->value,
			);
		}
	}

	$foundContentTypeHeader = false;
	if(!$requestEntity->inferredContentType) {
		foreach($requestEntity->headers as $header) {
			if(strtolower($header->key) === "content-type") {
				$foundContentTypeHeader = true;
			}
		}
	}

	if(!$foundContentTypeHeader) {
		$contentType = match($type) {
			"json", "xml" => "application/$type",
			"text" => "text/plain",
			"form-multipart" => "multipart/form-data",
			"form-url" => "application/x-www-form-urlencoded",
			default => "application/octet-stream",
		};
		$requestEntity->inferContentType($contentType);
	}

	$requestEntity->setBody($bodyEntity);
	$requestRepository->update($requestEntity);
	$response->redirect("../$requestEntity->id/?editor=body");
}

function do_save_body_raw(
	RequestRepository $requestRepository,
	RequestEntity $requestEntity,
	Input $input,
	Response $response,
	Uri $uri,
):void {
	if(!$requestRepository instanceof PrivateRequestRepository) {
		$response->redirect(new UnauthorisedUri($uri, __FUNCTION__));
	}
	/** @var PrivateRequestRepository $requestRepository */

	$requestEntity->body->content = $input->getString("body-raw");
	$requestRepository->update($requestEntity);
	$response->redirect("../$requestEntity->id/?editor=body");
}

function do_new_body_parameter(
	RequestRepository $requestRepository,
	RequestEntity $requestEntity,
	Response $response,
	Uri $uri,
):void {
	if(!$requestRepository instanceof PrivateRequestRepository) {
		$response->redirect(new UnauthorisedUri($uri, __FUNCTION__));
	}
	/** @var PrivateRequestRepository $requestRepository */

	$requestEntity->body->addBodyParameter();
	$requestRepository->update($requestEntity);
	$response->redirect("../$requestEntity->id/?editor=body&editor-action=new");
}

function do_save_body_parameter(
	RequestRepository $requestRepository,
	RequestEntity $requestEntity,
	Input $input,
	Response $response,
	Uri $uri,
):void {
	if(!$requestRepository instanceof PrivateRequestRepository) {
		$response->redirect(new UnauthorisedUri($uri, __FUNCTION__));
	}
	/** @var PrivateRequestRepository $requestRepository */

	$bodyParameterEntity = $requestEntity->body->getParameterById($input->getString("id"));
	$bodyParameterEntity->key = $input->getString("key");
	$bodyParameterEntity->value = $input->getString("value");
	$requestRepository->update($requestEntity);
	$response->redirect("../$requestEntity->id/?editor=body");
}

function do_delete_body_parameter(
	RequestRepository $requestRepository,
	RequestEntity $requestEntity,
	Input $input,
	Response $response,
	Uri $uri,
):void {
	if(!$requestRepository instanceof PrivateRequestRepository) {
		$response->redirect(new UnauthorisedUri($uri, __FUNCTION__));
	}
	/** @var PrivateRequestRepository $requestRepository */

	$bodyParameterEntity = $requestEntity->body->getParameterById($input->getString("id"));
	$requestEntity->body->deleteParameter($bodyParameterEntity);
	$requestRepository->update($requestEntity);
	$response->redirect("../$requestEntity->id/?editor=body");
}

function do_send(
	RequestRepository $requestRepository,
	ResponseRepository $responseRepository,
	SecretRepository $secretRepository,
	?RequestEntity $requestEntity,
	FetchHandler $fetchHandler,
	RateLimiter $rateLimiter,
	Response $response,
	ServerInfo $serverInfo,
	Uri $uri,
	Binder $binder,
	Session $session,
):void {
	if(!$requestEntity) {
		$response->reload();
	}

	if(!$requestRepository instanceof PrivateRequestRepository) {
		$response->redirect(new UnauthorisedUri($uri, __FUNCTION__));
	}
	/** @var PrivateRequestRepository $requestRepository */

	$requestEntity = $requestEntity->withInjectedSecrets($secretRepository->getAll());
	$requestUri = $requestEntity->getFetchableUri();
	$browserRequest = new BrowserRequest();
	if($browserRequest->isRequired($requestUri)) {
		$response->headers->set('Cache-Control', 'no-store');
		$payload = $browserRequest->prepare($requestEntity);
		$payload['token'] = bin2hex(random_bytes(32));
		$session->set("browserRequest:$requestEntity->id", [
			'token' => $payload['token'],
			'expires' => time() + 300,
		]);
		$binder->bindKeyValue('browserRequest', json_encode($payload, JSON_THROW_ON_ERROR));
		return;
	}
	$rateLimiter->limit($requestUri->getHost(), $serverInfo->getRemoteAddress());
	$responseEntity = $fetchHandler->fetchResponse($requestEntity);
// TODO: Stop deleting all the responses after issue #3 is implemented.
	$responseRepository->deleteAll($requestEntity);
	$responseRepository->storeResponse($requestEntity, $responseEntity);
	$response->reload();
}

function do_store_browser_response(
	RequestRepository $requestRepository,
	RequestEntity $requestEntity,
	ResponseRepository $responseRepository,
	Input $input,
	Session $session,
	Response $response,
	Uri $uri,
):void {
	if(!$requestRepository instanceof PrivateRequestRepository) {
		$response->redirect(new UnauthorisedUri($uri, __FUNCTION__));
		return;
	}
	$key = "browserRequest:$requestEntity->id";
	$pending = $session->get($key);
	if(!is_array($pending) || $pending['expires'] < time()
		|| !hash_equals($pending['token'], $input->getString('browser-token') ?? '')) {
		throw new FetchException('This browser request has expired or was already saved. Send it again.');
	}
	$responseEntity = (new BrowserResponse())->decode($input->getString('browser-response') ?? '');
	$session->remove($key);
	$responseRepository->deleteAll($requestEntity);
	$responseRepository->storeResponse($requestEntity, $responseEntity);
	$response->redirect($uri->withQueryValue('browser-saved', '1'));
}
