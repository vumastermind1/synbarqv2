<!DOCTYPE html>
<html lang="en-CA">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Synbarq - Enquiries</title>
  <link rel="icon" type="image/png" sizes="192x192" href="../assets/favicon-192.png">
  <link rel="stylesheet" href="../css/admin.css">
</head>
<body>
  <p class="skip-link"><a href="#admin-main">Skip to content</a></p>

  <section class="login-view" data-login-view hidden>
    <form class="login-card" data-login-form novalidate>
      <h1>Synbarq enquiries</h1>
      <p class="muted">Sign in to read and manage contact messages.</p>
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
        <strong>Synbarq enquiries</strong>
      </div>
      <div class="topbar-right">
        <span class="muted" data-admin-name></span>
        <button class="btn btn-ghost" type="button" data-logout>Sign out</button>
      </div>
    </header>

    <main id="admin-main" class="workspace">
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
  </div>

  <script src="../js/admin.js" defer></script>
</body>
</html>
