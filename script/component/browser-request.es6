let active = false;
const handled = new Set();

// Runs after both full navigation and Flux's partial form replacement.
document.addEventListener("flux:after-render", runPreparedRequest);
runPreparedRequest();
document.addEventListener("submit", event => {
	if(active && event.submitter?.value === "send"
		&& event.target.closest("request-editor")) {
		event.preventDefault();
		event.stopImmediatePropagation();
	}
}, true);

async function runPreparedRequest() {
	const element = document.querySelector("request-editor [data-browser-request]");
	if(active || !element?.textContent.trim()) return;
	const form = element.closest("form");
	const status = form.querySelector("[data-browser-status]");
	const button = form.querySelector("button[value=send]");
	let request;
	try {
		request = JSON.parse(element.textContent);
	} catch {
		return;
	}
	// Clear secrets from the handoff immediately and never replay a rendered request.
	element.textContent = "";
	if(handled.has(request.token)) return;
	handled.add(request.token);
	active = true;
	button.disabled = true;
	status.hidden = false;
	status.textContent = "Sending from your browser. Allow local network access if prompted…";
	let received = false;
	try {
		const result = await executeBrowserRequest(request);
		received = true;
		status.textContent = "Response received. Saving to your request history…";
		const data = new FormData(form);
		data.set("do", "store-browser-response");
		data.set("browser-token", request.token);
		data.set("browser-response", JSON.stringify(result));
		const saved = await fetch(form.action, {
			method: "POST", body: data, credentials: "same-origin",
		});
		if(!saved.ok || !saved.redirected
			|| new URL(saved.url).searchParams.get("browser-saved") !== "1") {
			throw new Error("The response could not be saved. The API request has already completed; sending again will repeat it.");
		}
		const destination = new URL(saved.url);
		destination.searchParams.delete("browser-saved");
		// Navigate with GET even if the handoff came from a full-page POST.
		location.replace(destination.href);
	} catch(error) {
		status.textContent = received ? error.message
			: `Browser request failed: ${error.message}. Check that the API is running, permits this site's origin with CORS (including OPTIONS preflight), and that local network permission is allowed. See the browser console for details. The request may have reached the API; it has not been retried.`;
	} finally {
		active = false;
		button.disabled = false;
	}
}

export async function executeBrowserRequest(request) {
	const url = new URL(request.url);
	if(!["http:", "https:"].includes(url.protocol)) throw new Error("Only HTTP and HTTPS are supported");
	const headers = new Headers();
	const forbidden = /^(accept-charset|accept-encoding|access-control-request-headers|access-control-request-method|connection|content-length|cookie|date|dnt|expect|host|keep-alive|origin|referer|set-cookie|te|trailer|transfer-encoding|upgrade|via|user-agent|proxy-.*|sec-.*)$/i;
	for(const [name, value] of Object.entries(request.headers)) {
		if(forbidden.test(name)) throw new Error(`The browser controls the ${name} header; remove it to send this request`);
		headers.append(name, value);
	}
	let body = request.body;
	if(request.parameters !== null) {
		body = new FormData();
		for(const [name, value] of request.parameters) body.append(name, value ?? "");
	}
	if(["GET", "HEAD"].includes(request.method.toUpperCase())) {
		if(body !== null && (!(typeof body === "string") || body.length > 0)) {
			throw new Error("Browsers do not support a body on GET or HEAD requests");
		}
		body = null;
	}
	const controller = new AbortController();
	const timeout = setTimeout(() => controller.abort(), 60000);
	const started = performance.now();
	try {
		const hostname = url.hostname.replace(/^\[|\]$/g, "").replace(/\.$/, "").toLowerCase();
		const loopback = hostname === "localhost" || hostname.endsWith(".localhost")
			|| hostname.startsWith("127.") || hostname === "::1" || hostname.startsWith("::ffff:7f");
		const response = await fetch(url.href, {
			method: request.method, headers, body, mode: "cors", credentials: "omit",
			cache: "no-store", signal: controller.signal,
			// Supporting browsers use this to handle HTTPS → HTTP local requests.
			targetAddressSpace: loopback ? "loopback" : "local",
		});
		const waiting = performance.now() - started;
		if(response.type === "opaque" || response.status === 0) throw new Error("The browser did not expose the response");
		const chunks = [];
		let bytes = 0;
		const reader = response.body?.getReader();
		if(reader) {
			while(true) {
				const {done, value} = await reader.read();
				if(done) break;
				bytes += value.length;
				if(bytes > request.maxBytes) {
					await reader.cancel();
					throw new Error("Response exceeds the browser response size limit");
				}
				chunks.push(value);
			}
		}
		const receiving = performance.now() - started - waiting;
		// Preserve binary images and non-UTF-8 response bodies through the HTML POST.
		let binary = "";
		for(const chunk of chunks) {
			for(let offset = 0; offset < chunk.length; offset += 8192) {
				binary += String.fromCharCode(...chunk.subarray(offset, offset + 8192));
			}
		}
		return {
			status: response.status, statusText: response.statusText,
			headers: [...response.headers], body: btoa(binary),
			millisecondsWaiting: waiting, millisecondsReceiving: receiving,
		};
	} finally {
		clearTimeout(timeout);
	}
}
