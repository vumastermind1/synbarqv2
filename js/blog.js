// Synbarq blog - reads the blog API (api/blog.php, api/post.php) and renders
// the index and article views. When the API is not executable (static preview
// or static hosting), it falls back to the published snapshot in content/blog-posts.json.
(function () {
  "use strict";

  var API_LIST = "api/blog.php";
  var API_POST = "api/post.php";
  var SNAPSHOT = "content/blog-posts.json";
  var PAGE_SIZE = 6;

  var PRACTICE = {
    "Cloud & Platform": {
      href: "services.html#cloud-computing",
      desc: "Landing zones, Kubernetes, FinOps and migrations, built and documented so your team can run them."
    },
    "AI & Data": {
      href: "services.html#ai-automation",
      desc: "Retrieval assistants, automation and data pipelines that hold up in production, with evaluation built in."
    },
    "End-to-End Delivery": {
      href: "services.html#end-to-end-delivery",
      desc: "Requirement gathering, project management, build, test and handover, with your operators in the room from week one."
    },
    "Cybersecurity": {
      href: "services.html#cybersecurity",
      desc: "Assessments, vCISO support, red team exercises and incident readiness for growing organisations."
    },
    "Software Development": {
      href: "services.html#development",
      desc: "Cloud-native applications, APIs and delivery pipelines from senior engineers who ship."
    },
    "Compliance & Certification": {
      href: "services.html#compliance",
      desc: "SOC 2, ISO 27001 and PCI DSS readiness, from evidence habits to audit support."
    },
    "IT Talent & Staffing": {
      href: "services.html#talent-staffing",
      desc: "Senior contractors, permanent hires and project teams, placed so knowledge stays with your team."
    }
  };

  function escapeHtml(value) {
    return String(value == null ? "" : value)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#39;");
  }

  /* ---------- Markdown subset, matching includes/blog.php ---------- */
  function inlineMd(text) {
    var out = escapeHtml(text);
    out = out.replace(/\[([^\]]+)\]\(([^)\s]+)\)/g, function (match, label, url) {
      var decoded = url.replace(/&amp;/g, "&");
      if (!/^(https?:\/\/|mailto:|\/|\.{0,2}\/|[a-z0-9_-]+\.html)/i.test(decoded)) return match;
      return '<a href="' + escapeHtml(decoded) + '" rel="noopener">' + label + "</a>";
    });
    out = out.replace(/\*\*([^*]+)\*\*/g, "<strong>$1</strong>");
    out = out.replace(/`([^`]+)`/g, "<code>$1</code>");
    return out;
  }

  function renderMarkdown(markdown) {
    var lines = String(markdown || "").replace(/\r\n?/g, "\n").split("\n");
    var html = [];
    var paragraph = [];
    var listType = null;
    var quote = [];

    function flushParagraph() {
      if (paragraph.length) {
        html.push("<p>" + inlineMd(paragraph.join(" ")) + "</p>");
        paragraph = [];
      }
    }
    function flushList() {
      if (listType) {
        html.push("</" + listType + ">");
        listType = null;
      }
    }
    function flushQuote() {
      if (quote.length) {
        html.push("<blockquote><p>" + inlineMd(quote.join(" ")) + "</p></blockquote>");
        quote = [];
      }
    }

    lines.forEach(function (raw) {
      var line = raw.trim();
      if (line === "") {
        flushParagraph();
        flushList();
        flushQuote();
        return;
      }
      var heading = /^(#{2,3})\s+(.+)$/.exec(line);
      if (heading) {
        flushParagraph();
        flushList();
        flushQuote();
        var level = heading[1].length;
        html.push("<h" + level + ">" + inlineMd(heading[2].trim()) + "</h" + level + ">");
        return;
      }
      var bullet = /^[-*]\s+(.+)$/.exec(line);
      if (bullet) {
        flushParagraph();
        flushQuote();
        if (listType !== "ul") {
          flushList();
          listType = "ul";
          html.push("<ul>");
        }
        html.push("<li>" + inlineMd(bullet[1].trim()) + "</li>");
        return;
      }
      var numbered = /^\d+[.)]\s+(.+)$/.exec(line);
      if (numbered) {
        flushParagraph();
        flushQuote();
        if (listType !== "ol") {
          flushList();
          listType = "ol";
          html.push("<ol>");
        }
        html.push("<li>" + inlineMd(numbered[1].trim()) + "</li>");
        return;
      }
      if (line.indexOf("> ") === 0) {
        flushParagraph();
        flushList();
        quote.push(line.slice(2).trim());
        return;
      }
      flushList();
      flushQuote();
      paragraph.push(line);
    });
    flushParagraph();
    flushList();
    flushQuote();
    return html.join("\n");
  }

  function readingMinutes(body) {
    var words = String(body || "").replace(/<[^>]+>/g, " ").trim().split(/\s+/).filter(Boolean).length;
    return Math.max(1, Math.ceil(words / 220));
  }

  function formatDate(iso) {
    if (!iso) return "";
    var date = new Date(iso);
    if (isNaN(date.getTime())) return "";
    return date.toLocaleDateString("en-CA", { month: "long", day: "numeric", year: "numeric", timeZone: "UTC" });
  }

  function normalizePost(raw) {
    var tags = Array.isArray(raw.tags) ? raw.tags : String(raw.tags || "").split(",");
    tags = tags.map(function (t) { return String(t).trim(); }).filter(Boolean);
    return {
      id: raw.id || 0,
      slug: String(raw.slug || ""),
      title: String(raw.title || ""),
      excerpt: String(raw.excerpt || ""),
      category: String(raw.category || ""),
      tags: tags,
      cover_image: String(raw.cover_image || ""),
      cover_alt: String(raw.cover_alt || ""),
      author_name: String(raw.author_name || ""),
      author_role: String(raw.author_role || ""),
      status: raw.status || "published",
      published_at: raw.published_at || null,
      reading_minutes: raw.reading_minutes || readingMinutes(raw.body),
      body: raw.body || "",
      html: raw.html || null
    };
  }

  function fetchJson(url) {
    return fetch(url, { headers: { Accept: "application/json" } }).then(function (res) {
      return res.text().then(function (text) {
        var parsed;
        try {
          parsed = JSON.parse(text);
        } catch (e) {
          var parseError = new Error("Response was not JSON");
          parseError.code = "not_json";
          throw parseError;
        }
        if (!res.ok) {
          var err = new Error((parsed && parsed.error && parsed.error.message) || "Request failed");
          err.status = res.status;
          err.body = parsed;
          throw err;
        }
        return parsed;
      });
    });
  }

  var snapshotPromise = null;
  function loadSnapshot() {
    if (!snapshotPromise) {
      snapshotPromise = fetchJson(SNAPSHOT).then(function (body) {
        var posts = Array.isArray(body.posts) ? body.posts : [];
        return posts.map(normalizePost).filter(function (post) {
          return post.slug && post.title;
        }).sort(function (a, b) {
          return String(b.published_at || "").localeCompare(String(a.published_at || ""));
        });
      });
    }
    return snapshotPromise;
  }

  function snapshotCategories(posts) {
    var counts = {};
    posts.forEach(function (post) {
      counts[post.category] = (counts[post.category] || 0) + 1;
    });
    return Object.keys(counts).sort().map(function (name) {
      return { name: name, count: counts[name] };
    });
  }

  function listFromSnapshot(params) {
    return loadSnapshot().then(function (all) {
      var q = String(params.q || "").toLowerCase();
      var items = all.filter(function (post) {
        if (params.category && post.category !== params.category) return false;
        if (q) {
          var haystack = (post.title + " " + post.excerpt + " " + post.body).toLowerCase();
          if (haystack.indexOf(q) === -1) return false;
        }
        return true;
      }).map(function (post) {
        var copy = Object.assign({}, post);
        delete copy.body;
        delete copy.html;
        return copy;
      });
      var limit = params.limit || PAGE_SIZE;
      var page = params.page || 1;
      var totalPages = Math.max(1, Math.ceil(items.length / limit));
      return {
        items: items.slice((page - 1) * limit, page * limit),
        categories: snapshotCategories(all),
        pagination: {
          page: page,
          per_page: limit,
          total: items.length,
          total_pages: totalPages,
          has_more: page < totalPages
        },
        source: "snapshot"
      };
    });
  }

  function loadList(params) {
    var query = [];
    query.push("limit=" + encodeURIComponent(params.limit || PAGE_SIZE));
    query.push("page=" + encodeURIComponent(params.page || 1));
    if (params.category) query.push("category=" + encodeURIComponent(params.category));
    if (params.q) query.push("q=" + encodeURIComponent(params.q));
    return fetchJson(API_LIST + "?" + query.join("&")).then(function (body) {
      return {
        items: (body.data.items || []).map(normalizePost),
        categories: body.data.categories || [],
        pagination: body.data.pagination || { has_more: false, page: 1 },
        source: "api"
      };
    }).catch(function () {
      return listFromSnapshot(params);
    });
  }

  function postFromSnapshot(slug) {
    return loadSnapshot().then(function (all) {
      var post = null;
      all.some(function (p) {
        if (p.slug === slug) {
          post = p;
          return true;
        }
        return false;
      });
      if (!post) {
        var missing = new Error("That article could not be found.");
        missing.status = 404;
        throw missing;
      }
      post = Object.assign({}, post);
      post.html = renderMarkdown(post.body);
      var related = all.filter(function (p) { return p.slug !== slug; })
        .sort(function (a, b) {
          var ac = a.category === post.category ? 0 : 1;
          var bc = b.category === post.category ? 0 : 1;
          return ac - bc || String(b.published_at || "").localeCompare(String(a.published_at || ""));
        })
        .slice(0, 3)
        .map(function (p) {
          var copy = Object.assign({}, p);
          delete copy.body;
          delete copy.html;
          return copy;
        });
      return { post: post, related: related, source: "snapshot" };
    });
  }

  function loadPost(slug) {
    return fetchJson(API_POST + "?slug=" + encodeURIComponent(slug)).then(function (body) {
      return {
        post: normalizePost(body.data.post),
        related: (body.data.related || []).map(normalizePost),
        source: "api"
      };
    }).catch(function (err) {
      if (err && err.status === 404) throw err;
      return postFromSnapshot(slug).catch(function (fallbackErr) {
        // On a live API, a real 404 stays a 404; network failures fall back to the snapshot.
        if (err && err.status === 404) throw err;
        throw fallbackErr;
      });
    });
  }

  /* ---------- Shared markup ---------- */
  var ARROW = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';

  function pad(n) {
    return n < 10 ? "0" + n : String(n);
  }

  function postUrl(slug) {
    return "blog-post.html?slug=" + encodeURIComponent(slug);
  }

  function metaHtml(post) {
    var parts = ['<span class="blog-cat">' + escapeHtml(post.category) + "</span>"];
    var date = formatDate(post.published_at);
    if (date) parts.push('<time datetime="' + escapeHtml(post.published_at) + '">' + escapeHtml(date) + "</time>");
    parts.push("<span>" + escapeHtml(post.reading_minutes) + " min read</span>");
    return parts.join('<span class="dot" aria-hidden="true">·</span>');
  }

  function mediaHtml(post, className, eager) {
    if (!post.cover_image) return "";
    return '<a class="' + className + '" href="' + escapeHtml(postUrl(post.slug)) + '" tabindex="-1" aria-hidden="true">' +
      '<img src="' + escapeHtml(post.cover_image) + '" alt="' + escapeHtml(post.cover_alt || post.title) + '" width="960" height="540" loading="' + (eager ? "eager" : "lazy") + '" decoding="async">' +
      "</a>";
  }

  function featuredHtml(post, number) {
    return '<article class="blog-featured">' +
      mediaHtml(post, "blog-featured-media", true) +
      '<div class="blog-featured-body">' +
        '<p class="blog-meta"><span class="blog-num">Nº ' + pad(number) + '</span><span class="dot" aria-hidden="true">·</span>' + metaHtml(post) + "</p>" +
        '<h2><a href="' + escapeHtml(postUrl(post.slug)) + '">' + escapeHtml(post.title) + "</a></h2>" +
        "<p>" + escapeHtml(post.excerpt) + "</p>" +
        '<a class="blog-link" href="' + escapeHtml(postUrl(post.slug)) + '">Read the field note ' + ARROW + "</a>" +
      "</div>" +
    "</article>";
  }

  function cardHtml(post, number) {
    return '<article class="blog-card">' +
      mediaHtml(post, "blog-card-media", false) +
      '<div class="blog-card-top"><span class="blog-num">Nº ' + pad(number) + '</span><span class="blog-cat">' + escapeHtml(post.category) + "</span></div>" +
      '<p class="blog-meta">' + metaHtml(post).replace(/^<span class="blog-cat">[^<]*<\/span><span class="dot" aria-hidden="true">·<\/span>/, "") + "</p>" +
      '<h3><a href="' + escapeHtml(postUrl(post.slug)) + '">' + escapeHtml(post.title) + "</a></h3>" +
      "<p>" + escapeHtml(post.excerpt) + "</p>" +
      '<a class="blog-link" href="' + escapeHtml(postUrl(post.slug)) + '">Read the note ' + ARROW + "</a>" +
    "</article>";
  }

  function skeletonHtml() {
    return '<div class="blog-skeleton" aria-hidden="true">' +
      '<div class="blog-skel-featured"><span class="skel skel-media"></span><div><span class="skel skel-line skel-short"></span><span class="skel skel-title"></span><span class="skel skel-line"></span><span class="skel skel-line"></span><span class="skel skel-line skel-short"></span></div></div>' +
      '<div class="blog-skel-grid">' +
        [1, 2].map(function () {
          return '<div><span class="skel skel-media"></span><span class="skel skel-line skel-short"></span><span class="skel skel-title"></span><span class="skel skel-line"></span></div>';
        }).join("") +
      "</div></div>";
  }

  /* ---------- Index page ---------- */
  function initIndex() {
    var chipsEl = document.querySelector("[data-blog-chips]");
    var formEl = document.querySelector("[data-blog-search]");
    var inputEl = formEl ? formEl.querySelector("input[type=search]") : null;
    var statusEl = document.querySelector("[data-blog-status]");
    var resultsEl = document.querySelector("[data-blog-results]");
    var featuredEl = document.querySelector("[data-blog-featured]");
    var gridEl = document.querySelector("[data-blog-grid]");
    var moreRowEl = document.querySelector("[data-blog-more-row]");
    var moreBtn = document.querySelector("[data-blog-more]");

    var state = { category: "", q: "", page: 1, items: [], pagination: { has_more: false } };
    var requestId = 0;
    var searchTimer = null;

    var params = new URLSearchParams(window.location.search);
    state.category = params.get("category") || "";
    state.q = params.get("q") || "";
    state.page = Math.max(1, parseInt(params.get("page") || "1", 10) || 1);
    if (inputEl) inputEl.value = state.q;

    function syncUrl() {
      var next = new URLSearchParams();
      if (state.category) next.set("category", state.category);
      if (state.q) next.set("q", state.q);
      if (state.page > 1) next.set("page", String(state.page));
      var qs = next.toString();
      var url = window.location.pathname + (qs ? "?" + qs : "");
      window.history.replaceState(null, "", url);
    }

    function showSkeleton() {
      if (statusEl) statusEl.innerHTML = "";
      if (featuredEl) featuredEl.innerHTML = "";
      if (gridEl) gridEl.innerHTML = "";
      if (moreRowEl) moreRowEl.hidden = true;
      if (resultsEl) {
        resultsEl.hidden = false;
        resultsEl.setAttribute("aria-busy", "true");
        resultsEl.innerHTML = skeletonHtml();
      }
    }

    function hideSkeleton() {
      if (!resultsEl) return;
      resultsEl.setAttribute("aria-busy", "false");
      if (resultsEl.querySelector(".blog-skeleton")) {
        resultsEl.innerHTML = "";
        if (featuredEl && !featuredEl.parentNode) resultsEl.appendChild(featuredEl);
        if (gridEl && !gridEl.parentNode) resultsEl.appendChild(gridEl);
        if (moreRowEl && !moreRowEl.parentNode) resultsEl.appendChild(moreRowEl);
      }
    }

    function renderChips(categories) {
      if (!chipsEl) return;
      var total = categories.reduce(function (sum, c) { return sum + c.count; }, 0);
      var html = '<button class="blog-chip" type="button" data-category="All" aria-pressed="' + (state.category === "" ? "true" : "false") + '">All notes<span class="blog-chip-count">' + total + "</span></button>";
      categories.forEach(function (cat) {
        html += '<button class="blog-chip" type="button" data-category="' + escapeHtml(cat.name) + '" aria-pressed="' + (state.category === cat.name ? "true" : "false") + '">' +
          escapeHtml(cat.name) + '<span class="blog-chip-count">' + cat.count + "</span></button>";
      });
      chipsEl.innerHTML = html;
    }

    function renderState(title, body, actions) {
      if (!statusEl) return;
      if (resultsEl) resultsEl.hidden = true;
      statusEl.innerHTML = '<div class="blog-state"><h2>' + escapeHtml(title) + "</h2><p>" + escapeHtml(body) + "</p>" + (actions || "") + "</div>";
      var retry = statusEl.querySelector("[data-blog-retry]");
      if (retry) retry.addEventListener("click", function () { load(false); });
      var clear = statusEl.querySelector("[data-blog-clear]");
      if (clear) clear.addEventListener("click", function () {
        state.category = "";
        state.q = "";
        state.page = 1;
        if (inputEl) inputEl.value = "";
        load(false);
      });
    }

    function renderResults() {
      hideSkeleton();
      if (statusEl) statusEl.innerHTML = "";
      if (resultsEl) resultsEl.hidden = false;

      if (state.items.length === 0) {
        var filtered = state.category || state.q;
        renderState(
          "No notes match that search",
          filtered ? "Try a different practice or a broader search term, or clear the filters to see every note." : "No notes have been published yet. Check back soon.",
          filtered ? '<button class="blog-btn" type="button" data-blog-clear>Clear filters</button>' : ""
        );
        return;
      }

      if (featuredEl) featuredEl.innerHTML = state.page === 1 ? featuredHtml(state.items[0], 1) : "";
      var rest = state.page === 1 ? state.items.slice(1) : state.items;
      var startNumber = state.page === 1 ? 2 : 1;
      if (gridEl) gridEl.innerHTML = rest.map(function (post, i) { return cardHtml(post, startNumber + i); }).join("");
      if (moreRowEl && moreBtn) {
        moreRowEl.hidden = !state.pagination.has_more;
        moreBtn.disabled = false;
        moreBtn.textContent = "Load older notes";
      }
    }

    function load(append) {
      var rid = ++requestId;
      if (!append) showSkeleton();
      else if (moreBtn) {
        moreBtn.disabled = true;
        moreBtn.textContent = "Loading...";
      }
      loadList({ category: state.category, q: state.q, page: state.page, limit: PAGE_SIZE }).then(function (data) {
        if (rid !== requestId) return;
        state.pagination = data.pagination;
        if (append) {
          var previous = state.items.length;
          state.items = state.items.concat(data.items);
          hideSkeleton();
          if (gridEl) {
            gridEl.insertAdjacentHTML("beforeend", data.items.map(function (post, i) { return cardHtml(post, previous + i + 1); }).join(""));
          }
          if (moreRowEl && moreBtn) {
            moreRowEl.hidden = !state.pagination.has_more;
            moreBtn.disabled = false;
            moreBtn.textContent = "Load older notes";
          }
        } else {
          state.items = data.items;
          renderChips(data.categories || []);
          renderResults();
          syncUrl();
        }
      }).catch(function () {
        if (rid !== requestId) return;
        hideSkeleton();
        renderState("We could not load the notes", "Something went wrong reaching the blog. Check your connection and try again.", '<button class="blog-btn blog-btn-primary" type="button" data-blog-retry>Try again</button>');
      });
    }

    if (chipsEl) {
      chipsEl.addEventListener("click", function (event) {
        var chip = event.target.closest(".blog-chip");
        if (!chip) return;
        var picked = chip.getAttribute("data-category") || "";
        state.category = picked === "All" ? "" : picked;
        state.page = 1;
        load(false);
      });
    }

    if (formEl) {
      formEl.addEventListener("submit", function (event) {
        event.preventDefault();
        clearTimeout(searchTimer);
        state.q = inputEl ? inputEl.value.trim() : "";
        state.page = 1;
        load(false);
      });
    }
    if (inputEl) {
      inputEl.addEventListener("input", function () {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(function () {
          var next = inputEl.value.trim();
          if (next === state.q) return;
          state.q = next;
          state.page = 1;
          load(false);
        }, 300);
      });
    }

    if (moreBtn) {
      moreBtn.addEventListener("click", function () {
        state.page += 1;
        load(true);
        syncUrl();
      });
    }

    load(false);
  }

  /* ---------- Article page ---------- */
  function initPost() {
    var loadingEl = document.querySelector("[data-post-loading]");
    var contentEl = document.querySelector("[data-post-content]");
    var errorEl = document.querySelector("[data-post-error]");
    var retryBtn = document.querySelector("[data-post-retry]");

    var params = new URLSearchParams(window.location.search);
    var slug = (params.get("slug") || "").trim();

    function showError(title, message) {
      if (loadingEl) loadingEl.hidden = true;
      if (contentEl) contentEl.hidden = true;
      if (errorEl) {
        errorEl.hidden = false;
        var h = errorEl.querySelector("[data-error-title]");
        var p = errorEl.querySelector("[data-error-message]");
        if (h) h.textContent = title;
        if (p) p.textContent = message;
      }
    }

    if (!slug) {
      showError("No article selected", "Pick a note from the blog index to start reading.");
      if (retryBtn) retryBtn.hidden = true;
      return;
    }

    function setText(selector, value) {
      var el = document.querySelector(selector);
      if (el) el.textContent = value;
    }

    function render(data) {
      var post = data.post;
      var practice = PRACTICE[post.category] || { href: "services.html", desc: "See how our senior engineers can help with this." };

      document.title = post.title + " - Synbarq Blog";
      var descMeta = document.querySelector('meta[name="description"]');
      if (descMeta) descMeta.setAttribute("content", post.excerpt);

      var hero = document.querySelector("[data-post-hero]");
      if (hero) hero.hidden = false;
      if (contentEl) contentEl.hidden = false;
      if (loadingEl) loadingEl.hidden = true;

      setText("[data-post-crumb-cat]", post.category);
      setText("[data-post-cat]", post.category);
      setText("[data-post-title]", post.title);
      setText("[data-post-excerpt]", post.excerpt);
      setText("[data-post-author]", post.author_name);
      setText("[data-post-role]", post.author_role);
      setText("[data-post-read]", post.reading_minutes + " min read");

      var dateEl = document.querySelector("[data-post-date]");
      if (dateEl) {
        dateEl.textContent = formatDate(post.published_at);
        dateEl.setAttribute("datetime", post.published_at || "");
      }

      var coverWrap = document.querySelector("[data-post-cover-wrap]");
      var coverImg = document.querySelector("[data-post-cover]");
      if (coverWrap && coverImg) {
        if (post.cover_image) {
          coverImg.src = post.cover_image;
          coverImg.alt = post.cover_alt || post.title;
          coverWrap.hidden = false;
        } else {
          coverWrap.hidden = true;
        }
      }

      var prose = document.querySelector("[data-post-prose]");
      if (prose) prose.innerHTML = post.html || renderMarkdown(post.body);

      setText("[data-aside-title]", post.category);
      setText("[data-aside-desc]", practice.desc);
      var asideLink = document.querySelector("[data-aside-link]");
      if (asideLink) {
        asideLink.href = practice.href;
        asideLink.innerHTML = "Explore " + escapeHtml(post.category) + " " + ARROW;
      }

      var tagsEl = document.querySelector("[data-post-tags]");
      if (tagsEl) {
        tagsEl.innerHTML = post.tags.map(function (tag) { return "<li>" + escapeHtml(tag) + "</li>"; }).join("");
        if (post.tags.length === 0) {
          var tagCard = tagsEl.closest(".blog-aside-card");
          if (tagCard) tagCard.hidden = true;
        }
      }

      var relatedSection = document.querySelector("[data-post-related]");
      var relatedGrid = document.querySelector("[data-related-grid]");
      if (relatedSection && relatedGrid) {
        if (data.related && data.related.length) {
          relatedGrid.innerHTML = data.related.map(function (p, i) { return cardHtml(p, i + 1); }).join("");
          relatedSection.hidden = false;
        } else {
          relatedSection.hidden = true;
        }
      }
    }

    function fetchPost() {
      if (loadingEl) loadingEl.hidden = false;
      if (contentEl) contentEl.hidden = true;
      if (errorEl) errorEl.hidden = true;
      loadPost(slug).then(render).catch(function (err) {
        if (err && err.status === 404) {
          showError("That article could not be found", "The link may be old or the note may have been unpublished. Browse the blog index for the latest field notes.");
        } else {
          showError("We could not load this article", "Something went wrong reaching the blog. Check your connection and try again.");
        }
      });
    }

    if (retryBtn) retryBtn.addEventListener("click", fetchPost);
    fetchPost();
  }

  if (document.body.getAttribute("data-blog-page") === "index") {
    initIndex();
  } else if (document.body.getAttribute("data-blog-page") === "post") {
    initPost();
  }
})();
