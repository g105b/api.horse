<?php
namespace App\Request;

use InvalidArgumentException;

/** Splits a single Bash command into tokens without invoking a shell or expanding its environment. */
class CurlCommandLexer {
	/** @return array<string> */
	public function split(string $command):array {
		if(str_contains($command, "\0")) {
			throw new InvalidArgumentException("The command contains a null byte.");
		}
		$tokens = [];
		$word = "";
		$started = false;
		$quote = "";
		$length = strlen($command);
		for($index = 0; $index < $length; $index++) {
			$char = $command[$index];
			if($quote === "'") {
				if($char === "'") {
					$quote = "";
				}
				else {
					$word .= $char;
				}
				continue;
			}
			if($char === "\\") {
				$next = $command[++$index] ?? "";
				if($next === "") {
					throw new InvalidArgumentException("The command ends with an unfinished escape.");
				}
				if($next === "\n") {
					continue;
				}
				if($next === "\r" && ($command[$index + 1] ?? "") === "\n") {
					$index++;
					continue;
				}
				if($quote === '"' && !str_contains('$`"\\', $next)) {
					$word .= "\\";
				}
				$word .= $next;
				$started = true;
				continue;
			}
			if($char === "`") {
				throw new InvalidArgumentException("Shell command substitutions are not supported.");
			}
			if($char === '$') {
				if($quote === "" && ($command[$index + 1] ?? "") === "'") {
					$word .= $this->ansiQuoted($command, $index);
					$started = true;
					continue;
				}
				$remaining = substr($command, $index);
				$variablePattern = '/^\$(?:\{([A-Za-z_][A-Za-z0-9_]*)\}|([A-Za-z_][A-Za-z0-9_]*))/';
				if(!preg_match($variablePattern, $remaining, $match)) {
					throw new InvalidArgumentException("Use simple Bash variables or literal quoted text.");
				}
				$word .= "{{" . ($match[1] ?: $match[2]) . "}}";
				$index += strlen($match[0]) - 1;
				$started = true;
				continue;
			}
			if($quote === '"') {
				if($char === '"') {
					$quote = "";
				}
				else {
					$word .= $char;
				}
				continue;
			}
			if($char === "'" || $char === '"') {
				$quote = $char;
				$started = true;
			}
			elseif(ctype_space($char)) {
				if($started) {
					$tokens []= $word;
					$word = "";
					$started = false;
				}
			}
			elseif(str_contains(";|&<>()\0", $char)) {
				throw new InvalidArgumentException("Paste a single cURL command without shell operators.");
			}
			else {
				$word .= $char;
				$started = true;
			}
		}
		if($quote !== "") {
			throw new InvalidArgumentException("The command contains an unclosed quote.");
		}
		if($started) {
			$tokens []= $word;
		}
		return $tokens;
	}

	private function ansiQuoted(string $command, int &$index):string {
		$value = "";
		$length = strlen($command);
		$index += 2;
		for(; $index < $length; $index++) {
			$char = $command[$index];
			if($char === "'") {
				if(str_contains($value, "\0")) {
					throw new InvalidArgumentException("Null bytes cannot be imported.");
				}
				return $value;
			}
			if($char !== "\\") {
				$value .= $char;
				continue;
			}
			$char = $command[++$index] ?? "";
			$escaped = match($char) {
				"n" => "\n", "r" => "\r", "t" => "\t", "a" => "\x07", "b" => "\x08",
				"e", "E" => "\x1b", "f" => "\f", "v" => "\v", "\\" => "\\", "'" => "'", '"' => '"',
				default => null,
			};
			if($escaped !== null) {
				$value .= $escaped;
			}
			elseif(preg_match('/^[0-7]{1,3}/', substr($command, $index), $match)) {
				$value .= chr(octdec($match[0]) % 256);
				$index += strlen($match[0]) - 1;
			}
			elseif($char === "x"
			&& preg_match('/^[0-9a-fA-F]{1,2}/', substr($command, $index + 1), $match)) {
				$value .= chr(hexdec($match[0]));
				$index += strlen($match[0]);
			}
			else {
				throw new InvalidArgumentException("Unsupported escape in a Bash quoted string.");
			}
		}
		throw new InvalidArgumentException("The command contains an unclosed quote.");
	}
}
