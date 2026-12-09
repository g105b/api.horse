document.querySelectorAll("request-topbar").forEach(component => {
	const sharePopover = component.querySelector("#shareModal");
	const shareLinkInput = sharePopover.querySelector("[name='shareLink']");
	const copyButton = component.querySelector(".copy-share-link");
	const nativeShareButton = component.querySelector(".share-native");

	copyButton.addEventListener("click", () => {
		shareLinkInput.select();
		navigator.clipboard?.writeText(shareLinkInput.value).catch(() => {
			// Leave the selected link available for manual copying if access is denied.
		});
	});

	if(typeof navigator.share === "function"
		&& (typeof navigator.canShare !== "function"
			|| navigator.canShare({url: shareLinkInput.value}))) {
		nativeShareButton.hidden = false;
		nativeShareButton.addEventListener("click", () => {
			navigator.share({url: shareLinkInput.value}).catch(() => {
				// The link remains available to copy if sharing is cancelled or fails.
			});
		});
	}
});
