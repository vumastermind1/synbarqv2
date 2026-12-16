// Synbarq homepage - header state, services dropdown and tab panels.
(function () {
  "use strict";

  var head = document.getElementById("siteHead");
  var toggle = document.querySelector(".nav-toggle");
  var nav = document.getElementById("site-nav");
  var menuItem = document.querySelector(".has-menu");
  var menuButton = document.querySelector(".nav-menu-btn");

  function updateHeader() {
    if (!head) return;
    head.classList.toggle("is-scrolled", window.scrollY > 16);
  }
  updateHeader();
  window.addEventListener("scroll", updateHeader, { passive: true });

  // Services dropdown in the header
  function setMenu(open) {
    if (!menuItem || !menuButton) return;
    menuItem.classList.toggle("is-open", open);
    if (open) menuItem.classList.remove("is-dismissed");
    menuButton.setAttribute("aria-expanded", open ? "true" : "false");
  }
  if (menuButton && menuItem) {
    menuButton.addEventListener("click", function (event) {
      event.stopPropagation();
      setMenu(!menuItem.classList.contains("is-open"));
    });
    menuItem.addEventListener("mouseleave", function () {
      menuItem.classList.remove("is-dismissed");
    });
    document.addEventListener("click", function (event) {
      if (!menuItem.contains(event.target)) setMenu(false);
    });
    document.addEventListener("keydown", function (event) {
      if (event.key === "Escape" && menuItem.classList.contains("is-open")) {
        menuItem.classList.add("is-dismissed");
        setMenu(false);
        menuButton.focus();
      }
    });
  }

  // Mobile navigation: main.js owns the open/close click; this keeps focus,
  // scroll and escape behaviour tidy around it.
  function closeMobileNav() {
    if (!nav || !toggle || !nav.classList.contains("is-open")) return;
    toggle.click();
  }
  if (nav && toggle) {
    var syncBody = function () {
      document.body.classList.toggle("nav-open", nav.classList.contains("is-open"));
      if (!nav.classList.contains("is-open")) setMenu(false);
    };
    new MutationObserver(syncBody).observe(nav, { attributes: true, attributeFilter: ["class"] });

    nav.addEventListener("click", function (event) {
      if (event.target.closest("a")) closeMobileNav();
    });
    document.addEventListener("keydown", function (event) {
      if (event.key === "Escape" && nav.classList.contains("is-open")) {
        closeMobileNav();
        toggle.focus();
      }
    });
    window.addEventListener("resize", function () {
      if (window.innerWidth > 980) closeMobileNav();
    });
  }

  // Accessible tab lists (services and sector panels)
  function initTabs(container) {
    if (!container) return;
    var tabs = Array.prototype.slice.call(container.querySelectorAll('[role="tab"]'));
    var panels = tabs.map(function (tab) {
      return document.getElementById(tab.getAttribute("aria-controls"));
    });

    function select(index, focus) {
      tabs.forEach(function (tab, i) {
        var on = i === index;
        tab.classList.toggle("is-active", on);
        tab.setAttribute("aria-selected", on ? "true" : "false");
        tab.tabIndex = on ? 0 : -1;
        if (panels[i]) panels[i].hidden = !on;
      });
      if (focus) tabs[index].focus();
    }

    tabs.forEach(function (tab, index) {
      tab.addEventListener("click", function () {
        select(index, false);
      });
      tab.addEventListener("keydown", function (event) {
        var next = null;
        if (event.key === "ArrowDown" || event.key === "ArrowRight") next = (index + 1) % tabs.length;
        else if (event.key === "ArrowUp" || event.key === "ArrowLeft") next = (index - 1 + tabs.length) % tabs.length;
        else if (event.key === "Home") next = 0;
        else if (event.key === "End") next = tabs.length - 1;
        if (next !== null) {
          event.preventDefault();
          select(next, true);
        }
      });
    });

    select(0, false);
  }

  initTabs(document.querySelector(".services-layout"));
  initTabs(document.querySelector(".expertise-copy"));
})();
