<!DOCTYPE html>
<html lang="en-CA">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Synbarq - Admin</title>
  <link rel="icon" type="image/png" sizes="192x192" href="../assets/favicon-192.png">
  <link rel="stylesheet" href="../css/admin.css">
</head>
<body>
  <p class="skip-link"><a href="#admin-main">Skip to content</a></p>

  <section class="login-view" data-login-view hidden>
    <form class="login-card" data-login-form novalidate>
      <h1>Synbarq admin</h1>
      <p class="muted">Sign in to manage contact messages and blog posts.</p>
      <div class="field">
        <label for="login-email">Email</label>
        <input type="email" id="login-email" name="email" autocomplete="username" required>
      </div>
      <div class="field">
        <label for="login-password">Password</label>
        <input type="password" id="login-password" name="password" autocomplete="current-password" required>
      </div>
      <button class="btn btn-primary" type="submit">Sign in</button>
      <p class="status" role="status" aria-live="polite" data-login-status></p>
    </form>
  </section>

  <div class="app-view" data-app-view hidden>
    <header class="topbar">
      <div class="topbar-brand">
        <span class="dot" aria-hidden="true"></span>
        <strong>Synbarq admin</strong>
      </div>
      <nav class="top-tabs" aria-label="Workspace">
        <button type="button" class="top-tab is-active" data-section-tab="enquiries" aria-pressed="true">Enquiries</button>
        <button type="button" class="top-tab" data-section-tab="blog" aria-pressed="false">Blog</button>
      </nav>
      <div class="topbar-right">
        <span class="muted" data-admin-name></span>
        <button class="btn btn-ghost" type="button" data-logout>Sign out</button>
      </div>
    </header>

    <main id="admin-main" class="workspace" data-section="enquiries">
      <section class="list-pane" aria-label="Messages">
        <div class="filters">
          <div class="tabs" role="group" aria-label="Message view">
            <button type="button" class="tab is-active" data-view="inbox">Inbox</button>
            <button type="button" class="tab" data-assigned="me">Mine</button>
            <button type="button" class="tab" data-assigned="unassigned">Unassigned</button>
            <button type="button" class="tab" data-view="deleted">Trash</button>
          </div>
          <div class="filter-row">
            <label class="visually-hidden" for="filter-status">Status</label>
            <select id="filter-status" data-status-filter>
              <option value="all">All statuses</option>
              <option value="new">New</option>
              <option value="assigned">Assigned</option>
              <option value="in_progress">In progress</option>
              <option value="replied">Replied</option>
              <option value="closed">Closed</option>
            </select>
            <label class="visually-hidden" for="filter-search">Search</label>
            <input type="search" id="filter-search" placeholder="Search name, email, text…" data-search>
          </div>
        </div>

        <p class="status inline" role="status" aria-live="polite" data-list-status></p>
        <ul class="message-list" data-message-list></ul>
        <div class="load-more">
          <button class="btn btn-ghost" type="button" data-load-more hidden>Load more</button>
        </div>
      </section>

      <section class="detail-pane" aria-label="Message detail">
        <p class="empty-state" data-detail-empty>Select a message to read it.</p>

        <article class="detail" data-detail hidden>
          <header class="detail-head">
            <div>
              <h2 data-detail-subject>Message</h2>
              <p class="muted" data-detail-meta></p>
            </div>
            <span class="badge" data-detail-badge></span>
          </header>

          <dl class="detail-meta">
            <div><dt>From</dt><dd data-detail-from></dd></div>
            <div><dt>Email</dt><dd><a data-detail-email></a></dd></div>
            <div><dt>Company</dt><dd data-detail-company></dd></div>
            <div><dt>Received</dt><dd data-detail-received></dd></div>
          </dl>

          <div class="detail-body" data-detail-body></div>

          <div class="controls">
            <div class="field">
              <label for="detail-status">Status</label>
              <select id="detail-status" data-edit-status>
                <option value="new">New</option>
                <option value="assigned">Assigned</option>
                <option value="in_progress">In progress</option>
                <option value="replied">Replied</option>
                <option value="closed">Closed</option>
              </select>
            </div>
            <div class="field">
              <label for="detail-assignee">Assigned to</label>
              <select id="detail-assignee" data-edit-assignee></select>
            </div>
            <div class="field actions">
              <button class="btn btn-danger" type="button" data-delete>Move to trash</button>
              <button class="btn btn-ghost" type="button" data-restore hidden>Restore</button>
            </div>
          </div>
          <p class="status inline" role="status" aria-live="polite" data-detail-status></p>

          <section class="notes" aria-label="Internal notes">
            <h3>Internal notes</h3>
            <ul class="note-list" data-note-list></ul>
            <form class="note-form" data-note-form novalidate>
              <label class="visually-hidden" for="note-body">New note</label>
              <textarea id="note-body" name="body" rows="3" maxlength="2000" placeholder="Add a note for the team…" required></textarea>
              <button class="btn btn-primary" type="submit">Add note</button>
            </form>
            <p class="status inline" role="status" aria-live="polite" data-note-status></p>
          </section>
        </article>
      </section>
    </main>

    <main id="blog-main" class="workspace blog-workspace" data-section="blog" hidden>
      <section class="list-pane" aria-label="Blog posts">
        <div class="filters">
          <div class="pane-head">
            <h2>Blog posts</h2>
            <button class="btn btn-primary" type="button" data-post-new>New post</button>
          </div>
          <div class="tabs" role="group" aria-label="Post view">
            <button type="button" class="tab post-tab is-active" data-post-tab="all" aria-pressed="true">All <span class="tab-count" data-count-all>0</span></button>
            <button type="button" class="tab post-tab" data-post-tab="published" aria-pressed="false">Published <span class="tab-count" data-count-published>0</span></button>
            <button type="button" class="tab post-tab" data-post-tab="draft" aria-pressed="false">Drafts <span class="tab-count" data-count-draft>0</span></button>
            <button type="button" class="tab post-tab" data-post-tab="trash" aria-pressed="false">Trash <span class="tab-count" data-count-trash>0</span></button>
          </div>
          <div class="filter-row single">
            <label class="visually-hidden" for="post-search">Search posts</label>
            <input type="search" id="post-search" placeholder="Search title, excerpt, category…" data-post-search>
          </div>
        </div>

        <p class="status inline" role="status" aria-live="polite" data-post-list-status></p>
        <ul class="message-list" data-post-list></ul>
        <div class="load-more">
          <button class="btn btn-ghost" type="button" data-post-load-more hidden>Load more</button>
        </div>
      </section>

      <section class="detail-pane" aria-label="Post editor">
        <p class="empty-state" data-post-empty>Select a post to edit it, or choose New post to write one.</p>

        <form class="detail post-form" data-post-form hidden novalidate>
          <header class="detail-head">
            <div>
              <h2 data-post-form-title>New post</h2>
              <p class="muted" data-post-form-meta></p>
            </div>
            <span class="badge" data-post-form-badge></span>
          </header>

          <div class="field">
            <label for="post-title">Title</label>
            <input id="post-title" name="title" type="text" maxlength="200" required>
            <p class="field-error" data-error-for="title"></p>
          </div>

          <div class="form-grid two">
            <div class="field">
              <label for="post-slug">Slug (URL)</label>
              <input id="post-slug" name="slug" type="text" maxlength="190" pattern="[a-z0-9]+(-[a-z0-9]+)*" placeholder="generated from the title">
              <p class="field-error" data-error-for="slug"></p>
            </div>
            <div class="field">
              <label for="post-category">Practice category</label>
              <select id="post-category" name="category" data-post-category></select>
              <p class="field-error" data-error-for="category"></p>
            </div>
          </div>

          <div class="field">
            <label for="post-excerpt">Excerpt</label>
            <textarea id="post-excerpt" name="excerpt" rows="2" maxlength="500" required></textarea>
            <p class="hint">20 to 500 characters. Shown on cards, search results and the article header.</p>
            <p class="field-error" data-error-for="excerpt"></p>
          </div>

          <div class="form-grid two">
            <div class="field">
              <label for="post-author">Author or practice</label>
              <input id="post-author" name="author_name" type="text" maxlength="120" required>
              <p class="field-error" data-error-for="author_name"></p>
            </div>
            <div class="field">
              <label for="post-role">Author role</label>
              <input id="post-role" name="author_role" type="text" maxlength="120">
              <p class="field-error" data-error-for="author_role"></p>
            </div>
          </div>

          <div class="field">
            <label for="post-tags">Tags</label>
            <input id="post-tags" name="tags" type="text" placeholder="FinOps, AWS, Cost governance">
            <p class="hint">Comma separated, up to 8 tags of 40 characters each.</p>
            <p class="field-error" data-error-for="tags"></p>
          </div>

          <div class="form-grid two">
            <div class="field">
              <label for="post-cover">Cover image path</label>
              <input id="post-cover" name="cover_image" type="text" maxlength="255" placeholder="public/stock/photo.jpg">
              <p class="field-error" data-error-for="cover_image"></p>
            </div>
            <div class="field">
              <label for="post-cover-alt">Cover alt text</label>
              <input id="post-cover-alt" name="cover_alt" type="text" maxlength="255">
              <p class="field-error" data-error-for="cover_alt"></p>
            </div>
          </div>

          <div class="form-grid two">
            <div class="field">
              <label for="post-status">Status</label>
              <select id="post-status" name="status">
                <option value="draft">Draft</option>
                <option value="published">Published</option>
              </select>
              <p class="field-error" data-error-for="status"></p>
            </div>
            <div class="field">
              <label for="post-published">Publish date (UTC)</label>
              <input id="post-published" name="published_at" type="datetime-local">
              <p class="hint">Leave blank to publish now.</p>
              <p class="field-error" data-error-for="published_at"></p>
            </div>
          </div>

          <div class="field">
            <label for="post-body">Body (Markdown)</label>
            <textarea id="post-body" name="body" rows="16" maxlength="60000" required></textarea>
            <p class="hint">Use ## for headings, - or 1. for lists, &gt; for a pull quote, **bold**, `code` and [text](url).</p>
            <p class="field-error" data-error-for="body"></p>
          </div>

          <div class="form-actions">
            <button class="btn btn-primary" type="submit">Save post</button>
            <button class="btn btn-ghost" type="button" data-post-publish>Publish now</button>
            <button class="btn btn-danger" type="button" data-post-delete>Move to trash</button>
            <button class="btn btn-ghost" type="button" data-post-restore hidden>Restore post</button>
            <a class="btn btn-ghost" data-post-view-link href="../blog.html" target="_blank" rel="noopener" hidden>View on site</a>
          </div>
          <p class="status inline" role="status" aria-live="polite" data-post-status></p>
        </form>
      </section>
    </main>
  </div>

  <script src="../js/admin.js" defer></script>
</body>
</html>
