<?php
namespace App\Request;

class CurlCommand {
	public function build(RequestEntity $request):string {
		if(!$request->method || !$request->endpoint) {
			return "INCOMPLETE";
		}

		$parts = ["curl --location", "--request " . $this->quote(strtoupper($request->method))];
		$parts []= "--url " . $this->quote((string)$request->getFetchableUri(), true);
		foreach($request->headers ?? [] as $header) {
			if($header->key !== "") {
				$parts []= "--header " . $this->quote("$header->key: $header->value");
			}
		}
		if($request->body instanceof BodyEntityForm) {
			$option = $request->body instanceof BodyEntityMultipart ? "--form-string" : "--data-urlencode";
			foreach($request->body->parameters ?? [] as $parameter) {
				$parts []= $option . " " . $this->quote("$parameter->key=$parameter->value");
			}
		}
		elseif($request->body) {
			$parts []= "--data-raw " . $this->quote((string)$request->body);
		}

		return implode(" \\\n  ", $parts);
	}

	private function quote(string $value, bool $uri = false):string {
		// URI construction encodes braces; restore only secret placeholders.
		if($uri) {
			$value = preg_replace_callback(
				'/%7B%7B(.*?)%7D%7D/i',
				fn(array $match) => "{{" . urldecode($match[1]) . "}}",
				$value,
			);
		}
		$parts = preg_split('/(\{\{.*?\}\})/s', $value, flags: PREG_SPLIT_DELIM_CAPTURE);
		$result = "";
		foreach($parts as $index => $part) {
			if($index % 2) {
				$name = strtoupper(substr($part, 2, -2));
				$name = preg_replace('/[^A-Z0-9_]/', '_', $name);
				if($name === "" || ctype_digit($name[0])) {
					$name = "SECRET_" . $name;
				}
				$result .= '"${' . $name . '}"';
			}
			else {
				$result .= "'" . str_replace("'", "'\\''", $part) . "'";
			}
		}
		return $result;
	}
}
