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
    switchSection("enquiries");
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

  var tabs = $$('[data-section="enquiries"] .tab');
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

  /* ---------- blog workspace ---------- */

  var blog = {
    loaded: false,
    items: [],
    counts: { all: 0, published: 0, draft: 0, trash: 0 },
    cursor: null,
    hasMore: false,
    tab: "all",
    q: "",
    selectedId: null,
    current: null,
    categories: [],
    slugTouched: false
  };

  var sectionTabs = $$("[data-section-tab]");
  var enquiriesPane = $('[data-section="enquiries"]');
  var blogPane = $('[data-section="blog"]');

  function switchSection(name) {
    sectionTabs.forEach(function (tab) {
      var active = tab.getAttribute("data-section-tab") === name;
      tab.classList.toggle("is-active", active);
      tab.setAttribute("aria-pressed", active ? "true" : "false");
    });
    enquiriesPane.hidden = name !== "enquiries";
    blogPane.hidden = name !== "blog";
    if (name === "blog" && !blog.loaded) {
      blog.loaded = true;
      loadPosts(true);
    }
  }

  sectionTabs.forEach(function (tab) {
    tab.addEventListener("click", function () {
      switchSection(tab.getAttribute("data-section-tab"));
    });
  });

  var postListStatus = $("[data-post-list-status]");
  var postList = $("[data-post-list]");
  var postLoadMore = $("[data-post-load-more]");
  var postSearch = $("[data-post-search]");
  var postTabs = $$(".post-tab");
  var postEmpty = $("[data-post-empty]");
  var postForm = $("[data-post-form]");
  var postStatus = $("[data-post-status]");
  var postFormTitle = $("[data-post-form-title]");
  var postFormMeta = $("[data-post-form-meta]");
  var postFormBadge = $("[data-post-form-badge]");
  var postPublishBtn = $("[data-post-publish]");
  var postDeleteBtn = $("[data-post-delete]");
  var postRestoreBtn = $("[data-post-restore]");
  var postViewLink = $("[data-post-view-link]");
  var categorySelect = $("[data-post-category]");

  function slugify(text) {
    return String(text || "").toLowerCase().trim().replace(/[^a-z0-9]+/g, "-").replace(/^-+|-+$/g, "");
  }

  function formatPostDate(value) {
    if (!value) return "-";
    var date = new Date(value);
    if (isNaN(date.getTime())) return String(value);
    return date.toLocaleString("en-CA", {
      year: "numeric", month: "short", day: "numeric", hour: "2-digit", minute: "2-digit", timeZone: "UTC"
    }) + " UTC";
  }

  function fillCategories(selected) {
    if (!categorySelect) return;
    categorySelect.textContent = "";
    blog.categories.forEach(function (name) {
      categorySelect.appendChild(el("option", { value: name }, [name]));
    });
    if (selected && blog.categories.indexOf(selected) !== -1) categorySelect.value = selected;
  }

  function updatePostCounts() {
    ["all", "published", "draft", "trash"].forEach(function (key) {
      var node = $("[data-count-" + key + "]");
      if (node) node.textContent = String(blog.counts[key] || 0);
    });
  }

  function postQuery() {
    var params = new URLSearchParams();
    params.set("limit", "25");
    if (blog.tab === "trash") params.set("view", "trash");
    else if (blog.tab === "published" || blog.tab === "draft") params.set("status", blog.tab);
    if (blog.q) params.set("q", blog.q);
    if (blog.cursor) params.set("cursor", String(blog.cursor));
    return params.toString();
  }

  function loadPosts(reset) {
    if (reset) {
      blog.cursor = null;
      blog.items = [];
    }
    setStatus(postListStatus, "Loading…");
    request("posts.php?" + postQuery())
      .then(function (result) {
        if (result.status === 401) return showLogin("Your session expired. Sign in again.");
        if (!result.ok) {
          setStatus(postListStatus, errorMessage(result, "Could not load posts."), "error");
          return;
        }
        var data = result.body.data;
        blog.categories = data.categories || blog.categories;
        if (categorySelect && !categorySelect.options.length) fillCategories();
        blog.counts = data.counts || blog.counts;
        updatePostCounts();
        blog.items = reset ? data.items : blog.items.concat(data.items);
        blog.hasMore = data.pagination.has_more;
        blog.cursor = data.pagination.next_cursor;
        renderPostList();
        if (blog.items.length === 0) {
          setStatus(postListStatus, blog.tab === "trash" ? "Trash is empty." : "No posts in this view yet.", "");
        } else {
          setStatus(postListStatus, "", "");
        }
      })
      .catch(function () { setStatus(postListStatus, "Network problem while loading posts.", "error"); });
  }

  function renderPostList() {
    postList.textContent = "";
    blog.items.forEach(function (post) {
      var isActive = post.id === blog.selectedId;
      var trashed = Boolean(post.deleted_at);
      var tags = [
        el("span", { className: "badge " + (trashed ? "is-trash" : "status-" + post.status), text: trashed ? "trash" : post.status })
      ];
      if (post.category) tags.push(el("span", { className: "badge", text: post.category }));
      var button = el("button", {
        type: "button",
        className: "message-row" + (isActive ? " is-active" : ""),
        "aria-current": isActive ? "true" : null,
        onclick: function () { openPost(post.id); }
      }, [
        el("span", { className: "message-row-top" }, [
          el("span", { className: "message-row-name", text: post.title }),
          el("span", { className: "message-row-time", text: formatPostDate(post.published_at || post.updated_at) })
        ]),
        el("p", { className: "message-row-excerpt", text: post.excerpt || "" }),
        el("span", { className: "message-row-tags" }, tags)
      ]);
      postList.appendChild(el("li", {}, [button]));
    });
    postLoadMore.hidden = !blog.hasMore;
  }

  postTabs.forEach(function (tab) {
    tab.addEventListener("click", function () {
      postTabs.forEach(function (other) {
        other.classList.remove("is-active");
        other.setAttribute("aria-pressed", "false");
      });
      tab.classList.add("is-active");
      tab.setAttribute("aria-pressed", "true");
      blog.tab = tab.getAttribute("data-post-tab");
      loadPosts(true);
    });
  });

  var postSearchTimer = null;
  postSearch.addEventListener("input", function (event) {
    var value = event.target.value.trim();
    clearTimeout(postSearchTimer);
    postSearchTimer = setTimeout(function () {
      blog.q = value;
      loadPosts(true);
    }, 300);
  });

  postLoadMore.addEventListener("click", function () { loadPosts(false); });

  function clearFieldErrors() {
    $$("[data-error-for]", postForm).forEach(function (node) { node.textContent = ""; });
    $$("input, select, textarea", postForm).forEach(function (node) { node.removeAttribute("aria-invalid"); });
  }

  function showFieldErrors(details) {
    var firstControl = null;
    Object.keys(details || {}).forEach(function (key) {
      var message = details[key] && details[key][0] ? details[key][0] : "Invalid value.";
      var node = $('[data-error-for="' + key + '"]', postForm);
      if (node) node.textContent = message;
      var control = postForm.elements[key];
      if (control && control.setAttribute) {
        control.setAttribute("aria-invalid", "true");
        if (!firstControl) firstControl = control;
      }
    });
    if (firstControl && firstControl.focus) firstControl.focus();
  }

  function setFormLocked(locked) {
    $$("input, select, textarea", postForm).forEach(function (control) { control.disabled = locked; });
    postForm.querySelector('button[type="submit"]').disabled = locked;
    postPublishBtn.hidden = locked;
    postDeleteBtn.hidden = locked;
  }

  function fillPostForm(post) {
    clearFieldErrors();
    setStatus(postStatus, "", "");
    postEmpty.hidden = true;
    postForm.hidden = false;

    var f = postForm.elements;
    if (!post) {
      postForm.reset();
      fillCategories(blog.categories[0] || "");
      f.status.value = "draft";
      postFormTitle.textContent = "New post";
      postFormMeta.textContent = "Nothing is published until you save it as published.";
      postFormBadge.textContent = "new";
      postFormBadge.className = "badge status-draft";
      setFormLocked(false);
      postRestoreBtn.hidden = true;
      postViewLink.hidden = true;
      postPublishBtn.textContent = "Publish now";
      blog.slugTouched = false;
      f.title.focus();
      return;
    }

    fillCategories(post.category);
    f.title.value = post.title || "";
    f.slug.value = post.slug || "";
    f.excerpt.value = post.excerpt || "";
    f.category.value = post.category || "";
    f.tags.value = (post.tags || []).join(", ");
    f.author_name.value = post.author_name || "";
    f.author_role.value = post.author_role || "";
    f.cover_image.value = post.cover_image || "";
    f.cover_alt.value = post.cover_alt || "";
    f.status.value = post.status || "draft";
    f.published_at.value = post.published_at ? String(post.published_at).slice(0, 16) : "";
    f.body.value = post.body || "";

    var trashed = Boolean(post.deleted_at);
    setFormLocked(trashed);
    postRestoreBtn.hidden = !trashed;
    postViewLink.hidden = !(post.status === "published" && !trashed);
    postViewLink.href = "../blog-post.html?slug=" + encodeURIComponent(post.slug || "");
    postPublishBtn.textContent = post.status === "published" ? "Update published post" : "Publish now";
    postFormTitle.textContent = post.status === "published" ? "Edit published post" : "Edit draft";
    postFormMeta.textContent = "#" + post.id + " · updated " + formatPostDate(post.updated_at);
    postFormBadge.textContent = trashed ? "trash" : post.status;
    postFormBadge.className = "badge " + (trashed ? "is-trash" : "status-" + post.status);
    blog.slugTouched = true;
  }

  function openPost(id) {
    blog.selectedId = id;
    renderPostList();
    setStatus(postStatus, "", "");
    request("post.php?id=" + encodeURIComponent(id))
      .then(function (result) {
        if (result.status === 401) return showLogin("Your session expired. Sign in again.");
        if (!result.ok) {
          setStatus(postStatus, errorMessage(result, "Could not open that post."), "error");
          return;
        }
        blog.current = result.body.data.post;
        if (result.body.data.categories) blog.categories = result.body.data.categories;
        fillPostForm(blog.current);
      })
      .catch(function () { setStatus(postStatus, "Network problem while opening the post.", "error"); });
  }

  function collectPostForm() {
    var f = postForm.elements;
    return {
      title: f.title.value.trim(),
      slug: f.slug.value.trim(),
      excerpt: f.excerpt.value.trim(),
      category: f.category.value,
      tags: f.tags.value.split(",").map(function (tag) { return tag.trim(); }).filter(Boolean),
      cover_image: f.cover_image.value.trim(),
      cover_alt: f.cover_alt.value.trim(),
      author_name: f.author_name.value.trim(),
      author_role: f.author_role.value.trim(),
      body: f.body.value,
      status: f.status.value,
      published_at: f.published_at.value || ""
    };
  }

  function savePost(forceStatus) {
    clearFieldErrors();
    if (forceStatus) postForm.elements.status.value = forceStatus;
    var payload = collectPostForm();

    var errors = {};
    if (payload.title.length < 4) errors.title = "Title must be 4 to 200 characters.";
    if (payload.excerpt.length < 20) errors.excerpt = "Excerpt must be 20 to 500 characters.";
    if (payload.author_name.length < 2) errors.author_name = "Author or practice name is required.";
    if (payload.cover_image && payload.cover_alt.length < 3) errors.cover_alt = "Describe the cover image for screen readers.";
    if (payload.body.trim().length < 100) errors.body = "Write at least 100 characters of body copy.";
    if (Object.keys(errors).length) {
      showFieldErrors(errors);
      setStatus(postStatus, errors[Object.keys(errors)[0]], "error");
      return;
    }

    var editingId = blog.current ? blog.current.id : null;
    var path = editingId ? "post.php?id=" + encodeURIComponent(editingId) : "posts.php";
    var method = editingId ? "PATCH" : "POST";
    var submitBtn = postForm.querySelector('button[type="submit"]');
    submitBtn.disabled = true;
    postPublishBtn.disabled = true;
    setStatus(postStatus, "Saving…");

    request(path, { method: method, body: payload })
      .then(function (result) {
        if (result.status === 401) return showLogin("Your session expired. Sign in again.");
        if (!result.ok) {
          var err = result.body && result.body.error;
          if (err && err.details) showFieldErrors(err.details);
          setStatus(postStatus, errorMessage(result, "Could not save the post."), "error");
          return;
        }
        blog.current = result.body.data.post;
        blog.selectedId = blog.current.id;
        fillPostForm(blog.current);
        setStatus(postStatus, blog.current.status === "published" ? "Published. It is live on the blog now." : "Draft saved.", "success");
        loadPosts(true);
      })
      .catch(function () { setStatus(postStatus, "Network problem - the post was not saved.", "error"); })
      .then(function () {
        submitBtn.disabled = Boolean(blog.current && blog.current.deleted_at);
        postPublishBtn.disabled = false;
      });
  }

  postForm.addEventListener("submit", function (event) {
    event.preventDefault();
    savePost(null);
  });

  postPublishBtn.addEventListener("click", function () { savePost("published"); });

  postDeleteBtn.addEventListener("click", function () {
    if (!blog.current) return;
    if (!window.confirm("Move this post to the trash? You can restore it later.")) return;
    request("post.php?id=" + encodeURIComponent(blog.current.id), { method: "DELETE" })
      .then(function (result) {
        if (result.status === 401) return showLogin("Your session expired. Sign in again.");
        if (!result.ok) {
          setStatus(postStatus, errorMessage(result, "Could not move the post to trash."), "error");
          return;
        }
        blog.current.deleted_at = result.body.data.post.deleted_at;
        fillPostForm(blog.current);
        setStatus(postStatus, "Moved to trash.", "success");
        loadPosts(true);
      })
      .catch(function () { setStatus(postStatus, "Network problem - the post was not moved to trash.", "error"); });
  });

  postRestoreBtn.addEventListener("click", function () {
    if (!blog.current) return;
    request("post.php?id=" + encodeURIComponent(blog.current.id), { method: "PATCH", body: { restore: true } })
      .then(function (result) {
        if (result.status === 401) return showLogin("Your session expired. Sign in again.");
        if (!result.ok) {
          setStatus(postStatus, errorMessage(result, "Could not restore the post."), "error");
          return;
        }
        blog.current = result.body.data.post;
        fillPostForm(blog.current);
        setStatus(postStatus, "Restored.", "success");
        loadPosts(true);
      })
      .catch(function () { setStatus(postStatus, "Network problem - the post was not restored.", "error"); });
  });

  $("[data-post-new]").addEventListener("click", function () {
    blog.selectedId = null;
    blog.current = null;
    renderPostList();
    fillPostForm(null);
  });

  postForm.elements.title.addEventListener("input", function (event) {
    if (blog.current || blog.slugTouched) return;
    postForm.elements.slug.value = slugify(event.target.value);
  });

  postForm.elements.slug.addEventListener("input", function () {
    blog.slugTouched = true;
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
