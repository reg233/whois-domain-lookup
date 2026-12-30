window.addEventListener("DOMContentLoaded", () => {
  const view = document.getElementById("dns-records-view");
  const dialog = document.getElementById("dns-records-dialog");

  if (!view || !dialog) {
    return;
  }

  const dialogClose = dialog.querySelector(".dialog-close");
  const form = dialog.querySelector("form");
  const inputBox = form.querySelector(".subdomain-input-box");
  const input = form.querySelector("input");
  const queryButton = form.querySelector("button");
  const multiStatus = dialog.querySelector(".multi-status");
  const result = dialog.querySelector(".dns-records-result");

  if (typeof HTMLDialogElement !== "function") {
    const cardItem = view.closest(".card-item");
    if (cardItem.parentElement.childElementCount === 1) {
      cardItem.closest(".card").remove();
    } else {
      cardItem.remove();
    }

    return;
  }

  view.addEventListener("click", () => {
    dialog.showModal();
    getData();
  });
  dialog.addEventListener("click", (e) => {
    if (e.target === dialog) {
      dialog.close();
    }
  });
  dialog.addEventListener("close", () => {
    input.value = "";
    queryButton.disabled = false;
    queryButton.dataset.loading = "false";

    controller.abort();
    if (timeoutId) {
      clearTimeout(timeoutId);
      timeoutId = undefined;
    }
  });
  dialogClose.addEventListener("click", () => {
    dialog.close();
  });
  form.addEventListener("submit", (e) => {
    e.preventDefault();

    getData(new FormData(form).get("subdomain"));
  });
  inputBox.addEventListener("click", () => {
    input.focus();
  });

  let controller = new AbortController();
  let timeoutId;

  const getData = async (subdomain) => {
    queryButton.disabled = true;
    queryButton.dataset.loading = "true";
    multiStatus.dataset.statusType = "loading";

    if (controller.abort) {
      controller = new AbortController();
    }
    if (timeoutId) {
      clearTimeout(timeoutId);
      timeoutId = undefined;
    }

    const startTime = Date.now();

    try {
      const params = new URLSearchParams();
      params.append("domain", dialog.dataset.domain);
      if (subdomain) {
        params.append("subdomain", subdomain);
      }

      const response = await fetch(`dns-records?${params.toString()}`, {
        signal: controller.signal,
      });

      if (!response.ok) {
        throw new Error();
      }

      const { domain, data } = await response.json();

      let innerHTML = "";

      for (const type in data) {
        const records = data[type];

        innerHTML += `<p class="dns-records-result-type">${type}</p>`;

        innerHTML += `<table class="dns-records-result-table">`;

        innerHTML += "<thead><tr><th>#</th>";
        const keys = Object.keys(records[0]);
        keys.forEach((key) => {
          innerHTML += `<th>${key}</th>`;
        });
        innerHTML += "</tr></thead>";

        innerHTML += "<tbody>";
        records.forEach((record, index) => {
          innerHTML += `<tr><td>${index + 1}</td>`;
          keys.forEach((key) => {
            let child = escapeHtml(record[key]);
            if ((type === "A" || type === "AAAA") && key === "value") {
              child = `<a href="https://ipinfo.io/${child}" rel="nofollow noopener noreferrer" target="_blank">${child}</a>`;
            }
            innerHTML += `<td>${child}</td>`;
          });
          innerHTML += `</tr>`;
        });
        innerHTML += "</tbody>";

        innerHTML += "</table>";
      }

      if (innerHTML) {
        innerHTML = `<span class="dns-records-result-title">DNS records for ${escapeHtml(domain)}</span>${innerHTML}`;
      }

      timeoutId = setTimeout(
        () => {
          queryButton.disabled = false;
          queryButton.dataset.loading = "false";
          multiStatus.dataset.statusType = innerHTML ? "" : "empty";
          result.innerHTML = innerHTML;
        },
        Math.max(0, 500 - (Date.now() - startTime)),
      );
    } catch (error) {
      if (error.name !== "AbortError") {
        timeoutId = setTimeout(
          () => {
            queryButton.disabled = false;
            queryButton.dataset.loading = "false";
            multiStatus.dataset.statusType = "error";
          },
          Math.max(0, 500 - (Date.now() - startTime)),
        );
      }
    }
  };

  const escapeHtml = (value) => {
    return String(value).replace(
      /[&<>"']/g,
      (char) => `&#${char.charCodeAt(0)};`,
    );
  };
});
