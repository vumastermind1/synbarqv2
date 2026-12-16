<?php
// Shared header/nav/footer for all Synbarq pages.

declare(strict_types=1);

function synbarq_current_page(): string
{
    return basename($_SERVER['SCRIPT_NAME'] ?? '');
}

function synbarq_header(): void
{
    $current = synbarq_current_page();
    $links = [
        'index.php' => 'Home',
        'services.php' => 'Services',
        'services.php#talent-staffing' => 'Hire Talent',
        'insights.php' => 'Insights',
        'blog.html' => 'Blog',
        'about.php' => 'About',
        'team.php' => 'Team',
        'contact.php' => 'Contact',
    ];
    ?>
  <header class="site-header">
    <div class="container header-inner">
      <a class="brand" href="index.php" aria-label="Synbarq home">
        <img class="brand-mark" src="assets/logo-mark.png" alt="" width="40" height="40"><span class="brand-name">Synbarq</span>
      </a>
      <nav class="site-nav" id="site-nav" aria-label="Main navigation">
<?php foreach ($links as $href => $label): ?>
        <a href="<?= $href ?>"<?= $href === $current ? ' aria-current="page"' : '' ?>><?= $label ?></a>
<?php endforeach; ?>
        <a class="lang-link" href="index-fr.html" lang="fr-CA" hreflang="fr-CA">Français</a>
        <a class="btn btn-primary nav-cta" href="contact.php">Book a consultation</a>
      </nav>
      <button class="nav-toggle" aria-expanded="false" aria-controls="site-nav">
        <span class="nav-toggle-bar" aria-hidden="true"></span>
        <span class="nav-toggle-bar" aria-hidden="true"></span>
        <span class="nav-toggle-bar" aria-hidden="true"></span>
        <span class="visually-hidden">Menu</span>
      </button>
    </div>
  </header>
    <?php
}

function synbarq_footer(): void
{
    ?>
  <footer class="site-footer">
    <div class="container footer-grid">
      <div>
        <img class="footer-logo" src="assets/logo-lockup.png" alt="Synbarq - Hardened at Hyperscale" width="760" height="687">
      </div>
      <div>
        <p class="footer-heading">Company</p>
        <a href="index.php">Home</a>
        <a href="services.php">Services</a>
        <a href="services.php#talent-staffing">Hire Talent</a>
        <a href="insights.php">Insights</a>
        <a href="blog.html">Blog</a>
        <a href="about.php">About</a>
        <a href="team.php">Team</a>
        <a href="contact.php">Contact</a>
      </div>
      <div>
        <p class="footer-heading">Get in touch</p>
        <a href="mailto:hello@synbarq.ca">hello@synbarq.ca</a>
      </div>
    </div>
    <div class="container footer-bottom">
      <p>&copy; <span data-year>2026</span> Synbarq. All rights reserved.</p>
      <p class="footer-legal">
        <a href="privacy.php">Privacy policy</a>
        <a href="terms.php">Terms of use</a>
        <a href="index-fr.html" lang="fr-CA" hreflang="fr-CA">Français</a>
      </p>
    </div>
  </footer>
    <?php
}
