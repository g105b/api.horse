<?php
namespace App\Request;

class BodyEntityRaw extends BodyEntity {

	// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
	public function addBodyParameter(string $key = "", string $value = ""):void {
		throw new BodyEntityRawCanNotHaveBodyParametersException();
	}

	public function __toString():string {
		return $this->content ?? "";
	}
}
