// JavaScript to show and hide the image modals

var imgModalOpener = null;

function openModal(modalId) {
    var modal = document.getElementById(modalId);
    imgModalOpener = document.activeElement;
    modal.style.display = "block";
    var closeButton = modal.querySelector(".imgmodal-close");
    if (closeButton) {
        closeButton.focus();
    }
}

function closeModal(modalId) {
    var modal = document.getElementById(modalId);
    modal.style.display = "none";
    if (imgModalOpener) {
        imgModalOpener.focus();
        imgModalOpener = null;
    }
}

// While a modal is open, Escape closes it and Tab stays on its only control, the close button.
document.addEventListener("keydown", function (event) {
    if (event.key !== "Escape" && event.key !== "Tab") {
        return;
    }
    document.querySelectorAll(".imgmodal").forEach(function (modal) {
        if (modal.style.display !== "block") {
            return;
        }
        if (event.key === "Escape") {
            closeModal(modal.id);
            return;
        }
        var closeButton = modal.querySelector("button.imgmodal-close");
        if (closeButton) {
            event.preventDefault();
            closeButton.focus();
        }
    });
});
