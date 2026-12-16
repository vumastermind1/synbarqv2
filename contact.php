<!DOCTYPE html>
<html lang="en-CA">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Contact - Synbarq</title>
  <meta name="description" content="Contact Synbarq - Canadian cloud, DevOps, AI and infrastructure consultancy. Email hello@synbarq.ca to book a consultation.">
  <link rel="canonical" href="https://synbarq.ca/contact.html">
  <link rel="icon" type="image/png" sizes="180x180" href="assets/favicon-180.png">
  <link rel="icon" type="image/png" sizes="192x192" href="assets/favicon-192.png">
  <link rel="apple-touch-icon" href="assets/favicon-180.png">
  <meta property="og:type" content="website">
  <meta property="og:site_name" content="Synbarq">
  <meta property="og:url" content="https://synbarq.ca/contact.html">
  <meta property="og:title" content="Contact - Synbarq">
  <meta property="og:description" content="Contact Synbarq - Canadian cloud, DevOps, AI and infrastructure consultancy. Email hello@synbarq.ca to book a consultation.">
  <meta property="og:locale" content="en_CA">
  <meta name="twitter:card" content="summary_large_image">
  <meta property="og:image" content="https://synbarq.ca/assets/og-image.jpg">
  <meta property="og:image:alt" content="Synbarq - Hardened at Hyperscale">
  <meta name="twitter:image" content="https://synbarq.ca/assets/og-image.jpg">
  <meta name="twitter:title" content="Contact - Synbarq">
  <meta name="twitter:description" content="Book a consultation with Synbarq.">
  <link rel="stylesheet" href="css/styles.css">
</head>
<body>
  <a class="skip-link" href="#main">Skip to content</a>
<?php require __DIR__ . '/includes/chrome.php'; synbarq_header(); ?>

  <main id="main">
    <section class="page-hero">
      <div class="container">
        <h1>Contact us</h1>
        <p class="lede">Tell us what you're trying to build, migrate or automate. We reply within one business day.</p>
      </div>
    </section>

    <section class="section">
      <div class="container contact-grid">
        <div class="contact-details">
          <h2 class="section-title">Direct</h2>
          <p><strong>Email:</strong> <a class="text-link" href="mailto:hello@synbarq.ca">hello@synbarq.ca</a></p>
          <p class="contact-note">Prefer email? Skip the form and write to us directly - it lands in the same inbox.</p>
        </div>

        <form class="contact-form" data-contact-form data-api="api/contact.php" method="post" action="api/contact.php" novalidate>
          <h2 class="section-title">Send a message</h2>
          <p class="form-hint">Your enquiry is saved securely so our team can reply. We never sell or share it.</p>
          <div class="field">
            <label for="name">Name</label>
            <input type="text" id="name" name="name" autocomplete="name" maxlength="120" required aria-describedby="name-error">
            <p class="field-error" id="name-error" data-error-for="name"></p>
          </div>
          <div class="field">
            <label for="email">Email</label>
            <input type="email" id="email" name="email" autocomplete="email" maxlength="190" required aria-describedby="email-error">
            <p class="field-error" id="email-error" data-error-for="email"></p>
          </div>
          <div class="field">
            <label for="company">Company <span class="optional">(optional)</span></label>
            <input type="text" id="company" name="company" autocomplete="organization" maxlength="190" aria-describedby="company-error">
            <p class="field-error" id="company-error" data-error-for="company"></p>
          </div>
          <div class="field">
            <label for="message">What can we help with?</label>
            <textarea id="message" name="message" rows="5" maxlength="5000" required aria-describedby="message-error"></textarea>
            <p class="field-error" id="message-error" data-error-for="message"></p>
          </div>
          <div class="hp" aria-hidden="true">
            <label for="website">Website</label>
            <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
          </div>
          <button class="btn btn-primary" type="submit">Send message</button>
          <p class="form-status" role="status" aria-live="polite" data-form-status></p>
        </form>
      </div>
    </section>
  </main>

<?php synbarq_footer(); ?>

  <script src="js/main.js" defer></script>
</body>
</html>
