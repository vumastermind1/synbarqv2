// Synbarq - single-page admin panel (enquiries)
(function () {
  "use strict";

  var API = "../api/admin/";
  var state = {
    admin: null,
    csrf: "",
    view: "inbox",
    assigned: "",
    status: "all",
    q: "",
    cursor: null,
    hasMore: false,
    messages: [],
    selectedId: null,
    admins: []
  };

  var $ = function (sel, root) { return (root || document).querySelector(sel); };
  var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };

  function el(tag, props, children) {
    var node = document.createElement(tag);
    Object.keys(props || {}).forEach(function (key) {
      var value = props[key];
      if (value === null || value === undefined || value === false) return;
      if (key === "text") node.textContent = value;
      else if (key === "className") node.className = value;
      else if (key.slice(0, 2) === "on") node.addEventListener(key.slice(2), value);
      else node.setAttribute(key, value === true ? "" : value);
    });
    (children || []).forEach(function (child) {
      if (child) node.appendChild(typeof child === "string" ? document.createTextNode(child) : child);
    });
    return node;
  }

  function formatDate(value) {
    if (!value) return "-";
    var date = new Date(String(value).replace(" ", "T") + "Z");
    if (isNaN(date.getTime())) return String(value);
    return date.toLocaleString("en-CA", {
      year: "numeric", month: "short", day: "numeric", hour: "2-digit", minute: "2-digit"
    }) + " UTC";
  }

  function setStatus(node, message, kind) {
    if (!node) return;
    node.textContent = message || "";
    node.className = "status" + (node.classList.contains("inline") ? " inline" : "") + (kind ? " is-" + kind : "");
  }

  function request(path, options) {
    options = options || {};
    var headers = { Accept: "application/json" };
    var init = { method: options.method || "GET", headers: headers, credentials: "same-origin" };
    if (options.body !== undefined) {
      headers["Content-Type"] = "application/json";
      init.body = JSON.stringify(options.body);
    }
    if (options.method && options.method !== "GET" && state.csrf) {
      headers["X-CSRF-Token"] = state.csrf;
    }
    return fetch(API + path, init).then(function (response) {
      return response.json().catch(function () { return {}; }).then(function (body) {
        return { ok: response.ok, status: response.status, body: body };
      });
    });
  }

  function errorMessage(result, fallback) {
    var error = (result && result.body && result.body.error) || {};
    var details = error.details ? Object.keys(error.details)[0] : null;
    if (details && error.details[details] && error.details[details][0]) return error.details[details][0];
    return error.message || fallback;
  }

  /* ---------- login ---------- */

  var loginView = $("[data-login-view]");
  var appView = $("[data-app-view]");
  var loginForm = $("[data-login-form]");
  var loginStatus = $("[data-login-status]");

  function showLogin(message) {
    appView.hidden = true;
    loginView.hidden = false;
    state.admin = null;
    state.csrf = "";
    if (message) setStatus(loginStatus, message, "error");
    var email = $("#login-email");
    if (email) email.focus();
  }

  loginForm.addEventListener("submit", function (event) {
    event.preventDefault();
    var email = loginForm.elements.email.value.trim();
    var password = loginForm.elements.password.value;
    if (!email || !password) {
      setStatus(loginStatus, "Enter your email and password.", "error");
      return;
    }
    var button = loginForm.querySelector("button[type=submit]");
    button.disabled = true;
    setStatus(loginStatus, "Signing in…");
    request("login.php", { method: "POST", body: { email: email, password: password } })
      .then(function (result) {
        if (!result.ok) {
          setStatus(loginStatus, errorMessage(result, "Sign-in failed."), "error");
          return;
        }
        state.admin = result.body.data;
        state.csrf = result.body.data.csrf_token;
        loginForm.reset();
        setStatus(loginStatus, "");
        startApp();
      })
      .catch(function () { setStatus(loginStatus, "Network problem - try again.", "error"); })
      .then(function () { button.disabled = false; });
  });

  $("[data-logout]").addEventListener("click", function () {
    request("logout.php", { method: "POST" }).then(function () {
      state.messages = [];
      state.selectedId = null;
      showLogin("");
      setStatus(loginStatus, "");
    });
  });

  /* ---------- app ---------- */

  function startApp() {
    loginView.hidden = true;
    appView.hidden = false;
    $("[data-admin-name]").textContent = state.admin.name;
    loadAdmins().then(function () {
      loadMessages(true);
      $("[data-search]").focus();
    });
  }

  function loadAdmins() {
    return request("admins.php").then(function (result) {
      if (!result.ok) return;
      state.admins = result.body.data;
      var select = $("[data-edit-assignee]");
      select.textContent = "";
      select.appendChild(el("option", { value: "" }, ["Unassigned"]));
      state.admins.forEach(function (admin) {
        select.appendChild(el("option", { value: String(admin.id) }, [admin.name]));
      });
    });
  }

  function buildQuery() {
    var params = new URLSearchParams();
    params.set("limit", "25");
    if (state.view && state.view !== "inbox") params.set("view", state.view);
    if (state.assigned) params.set("assigned", state.assigned);
    if (state.status && state.status !== "all") params.set("status", state.status);
    if (state.q) params.set("q", state.q);
    if (state.cursor) params.set("cursor", String(state.cursor));
    return params.toString();
  }

  var listStatus = $("[data-list-status]");
  var listNode = $("[data-message-list]");
  var loadMore = $("[data-load-more]");

  function loadMessages(reset) {
    if (reset) {
      state.cursor = null;
      state.messages = [];
    }
    setStatus(listStatus, "Loading…");
    request("messages.php?" + buildQuery())
      .then(function (result) {
        if (result.status === 401) return showLogin("Your session expired. Sign in again.");
        if (!result.ok) {
          setStatus(listStatus, errorMessage(result, "Could not load messages."), "error");
          return;
        }
        var data = result.body.data;
        state.messages = reset ? data.items : state.messages.concat(data.items);
        state.hasMore = data.pagination.has_more;
        state.cursor = data.pagination.next_cursor;
        renderList();
        setStatus(listStatus, state.messages.length === 0 ? "No messages in this view." : "", "");
      })
      .catch(function () { setStatus(listStatus, "Network problem while loading.", "error"); });
  }

  function statusBadge(status) {
    return el("span", { className: "badge status-" + status, text: status.replace("_", " ") });
  }

  function renderList() {
    listNode.textContent = "";
    state.messages.forEach(function (message) {
      var isActive = message.id === state.selectedId;
      var tags = [statusBadge(message.status)];
      if (message.assigned_name) tags.push(el("span", { className: "badge", text: message.assigned_name }));
      if (message.note_count > 0) {
        tags.push(el("span", { className: "badge", text: message.note_count + (message.note_count === 1 ? " note" : " notes") }));
      }
      if (message.deleted_at) tags.push(el("span", { className: "badge is-trash", text: "trash" }));

      var button = el("button", {
        type: "button",
        className: "message-row" + (isActive ? " is-active" : ""),
        "aria-current": isActive ? "true" : null,
        onclick: function () { openMessage(message.id); }
      }, [
        el("span", { className: "message-row-top" }, [
          el("span", { className: "message-row-name", text: message.name }),
          el("span", { className: "message-row-time", text: formatDate(message.created_at) })
        ]),
        el("p", { className: "message-row-excerpt", text: message.excerpt || "" }),
        el("span", { className: "message-row-tags" }, tags)
      ]);
      listNode.appendChild(el("li", {}, [button]));
    });
    loadMore.hidden = !state.hasMore;
  }

  /* ---------- filters ---------- */

  var tabs = $$(".tab");
  tabs.forEach(function (tab) {
    tab.addEventListener("click", function () {
      tabs.forEach(function (other) {
        other.classList.remove("is-active");
        other.removeAttribute("aria-pressed");
      });
      tab.classList.add("is-active");
      tab.setAttribute("aria-pressed", "true");

      state.view = "inbox";
      state.assigned = "";
      if (tab.dataset.view) state.view = tab.dataset.view;
      if (tab.dataset.assigned) state.assigned = tab.dataset.assigned;

      state.selectedId = null;
      closeDetail();
      loadMessages(true);
    });
  });

  $("[data-status-filter]").addEventListener("change", function (event) {
    state.status = event.target.value;
    loadMessages(true);
  });

  var searchTimer = null;
  $("[data-search]").addEventListener("input", function (event) {
    var value = event.target.value.trim();
    clearTimeout(searchTimer);
    searchTimer = setTimeout(function () {
      state.q = value;
      loadMessages(true);
    }, 300);
  });

  loadMore.addEventListener("click", function () { loadMessages(false); });

  /* ---------- detail ---------- */

  var detailNode = $("[data-detail]");
  var detailEmpty = $("[data-detail-empty]");
  var detailStatus = $("[data-detail-status]");
  var noteStatus = $("[data-note-status]");
  var noteList = $("[data-note-list]");
  var noteForm = $("[data-note-form]");
  var current = null;

  function closeDetail() {
    current = null;
    detailNode.hidden = true;
    detailEmpty.hidden = false;
  }

  function openMessage(id) {
    state.selectedId = id;
    renderList();
    setStatus(detailStatus, "");
    setStatus(noteStatus, "");
    request("message.php?id=" + encodeURIComponent(id))
      .then(function (result) {
        if (result.status === 401) return showLogin("Your session expired. Sign in again.");
        if (!result.ok) {
          setStatus(detailStatus, errorMessage(result, "Could not open that message."), "error");
          return;
        }
        current = result.body.data;
        renderDetail();
      })
      .catch(function () { setStatus(detailStatus, "Network problem while opening the message.", "error"); });
  }

  function renderDetail() {
    var message = current;
    detailEmpty.hidden = true;
    detailNode.hidden = false;

    $("[data-detail-subject]").textContent = "Message from " + message.name;
    $("[data-detail-meta]").textContent = "#" + message.id + " · received " + formatDate(message.created_at);
    $("[data-detail-badge]").textContent = message.deleted_at ? "in trash" : message.status.replace("_", " ");
    $("[data-detail-badge]").className = "badge " + (message.deleted_at ? "is-trash" : "status-" + message.status);

    $("[data-detail-from]").textContent = message.name;
    var emailLink = $("[data-detail-email]");
    emailLink.textContent = message.email;
    emailLink.href = "mailto:" + message.email;
    $("[data-detail-company]").textContent = message.company || "-";
    $("[data-detail-received]").textContent = formatDate(message.created_at);
    $("[data-detail-body]").textContent = message.message;

    var statusSelect = $("[data-edit-status]");
    var assigneeSelect = $("[data-edit-assignee]");
    statusSelect.value = message.status;
    assigneeSelect.value = message.assigned_to ? String(message.assigned_to) : "";

    var trashed = Boolean(message.deleted_at);
    statusSelect.disabled = trashed;
    assigneeSelect.disabled = trashed;
    $("[data-delete]").hidden = trashed;
    $("[data-restore]").hidden = !trashed;
    noteForm.querySelector("textarea").disabled = trashed;
    noteForm.querySelector("button").disabled = trashed;

    renderNotes(message.notes || []);
  }

  function renderNotes(notes) {
    noteList.textContent = "";
    if (notes.length === 0) {
      noteList.appendChild(el("li", { className: "muted", text: "No notes yet." }));
      return;
    }
    notes.forEach(function (note) {
      noteList.appendChild(el("li", {}, [
        el("span", { className: "note-meta", text: (note.admin_name || "Removed admin") + " · " + formatDate(note.created_at) }),
        el("p", { className: "note-body", text: note.body })
      ]));
    });
  }

  function patchMessage(payload, successText) {
    return request("message.php?id=" + current.id, { method: "PATCH", body: payload })
      .then(function (result) {
        if (result.status === 401) return showLogin("Your session expired. Sign in again.");
        if (!result.ok) {
          setStatus(detailStatus, errorMessage(result, "Update failed."), "error");
          renderDetail();
          return;
        }
        current.status = result.body.data.status;
        current.assigned_to = result.body.data.assigned_to;
        current.assigned_name = result.body.data.assigned_name;
        setStatus(detailStatus, successText, "success");
        renderDetail();
        refreshRow();
      })
      .catch(function () { setStatus(detailStatus, "Network problem - update not saved.", "error"); });
  }

  function refreshRow() {
    var row = state.messages.filter(function (m) { return m.id === current.id; })[0];
    if (!row) return;
    row.status = current.status;
    row.assigned_to = current.assigned_to;
    row.assigned_name = current.assigned_name;
    row.deleted_at = current.deleted_at;
    renderList();
  }

  $("[data-edit-status]").addEventListener("change", function (event) {
    if (!current) return;
    patchMessage({ status: event.target.value }, "Status saved.");
  });

  $("[data-edit-assignee]").addEventListener("change", function (event) {
    if (!current) return;
    var value = event.target.value;
    patchMessage({ assigned_to: value === "" ? null : Number(value) }, "Assignment saved.");
  });

  $("[data-delete]").addEventListener("click", function () {
    if (!current) return;
    if (!window.confirm("Move this message to the trash? You can restore it later.")) return;
    request("message.php?id=" + current.id, { method: "DELETE" })
      .then(function (result) {
        if (!result.ok) {
          setStatus(detailStatus, errorMessage(result, "Delete failed."), "error");
          return;
        }
        current.deleted_at = result.body.data.deleted_at;
        setStatus(detailStatus, "Moved to trash.", "success");
        renderDetail();
        refreshRow();
        loadMessages(true);
      })
      .catch(function () { setStatus(detailStatus, "Network problem - not deleted.", "error"); });
  });

  $("[data-restore]").addEventListener("click", function () {
    if (!current) return;
    request("restore.php", { method: "POST", body: { message_id: current.id } })
      .then(function (result) {
        if (!result.ok) {
          setStatus(detailStatus, errorMessage(result, "Restore failed."), "error");
          return;
        }
        current.deleted_at = null;
        setStatus(detailStatus, "Restored to the inbox.", "success");
        renderDetail();
        refreshRow();
        loadMessages(true);
      })
      .catch(function () { setStatus(detailStatus, "Network problem - not restored.", "error"); });
  });

  noteForm.addEventListener("submit", function (event) {
    event.preventDefault();
    if (!current) return;
    var textarea = noteForm.elements.body;
    var body = textarea.value.trim();
    if (body.length < 1) {
      setStatus(noteStatus, "Write a note first.", "error");
      return;
    }
    if (body.length > 2000) {
      setStatus(noteStatus, "Keep notes under 2000 characters.", "error");
      return;
    }
    var button = noteForm.querySelector("button");
    button.disabled = true;
    request("notes.php", { method: "POST", body: { message_id: current.id, body: body } })
      .then(function (result) {
        if (!result.ok) {
          setStatus(noteStatus, errorMessage(result, "Note not saved."), "error");
          return;
        }
        current.notes.push(result.body.data);
        textarea.value = "";
        renderNotes(current.notes);
        setStatus(noteStatus, "Note added.", "success");
        refreshRow();
      })
      .catch(function () { setStatus(noteStatus, "Network problem - note not saved.", "error"); })
      .then(function () {
        button.disabled = Boolean(current && current.deleted_at);
      });
  });

  /* ---------- boot ---------- */

  request("session.php")
    .then(function (result) {
      if (!result.ok) return showLogin("");
      state.admin = result.body.data;
      state.csrf = result.body.data.csrf_token;
      startApp();
    })
    .catch(function () { showLogin("Cannot reach the server. Try reloading."); });
})();
