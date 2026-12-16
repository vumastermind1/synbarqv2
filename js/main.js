// Synbarq - shared site behaviour
(function () {
  "use strict";

  var fr = (document.documentElement.lang || "").toLowerCase().indexOf("fr") === 0;
  var T = fr
    ? {
        nameMin: "Entrez votre nom (au moins 2 caractères).",
        nameMax: "Gardez votre nom sous 120 caractères.",
        emailRequired: "Entrez votre adresse courriel.",
        emailInvalid: "Entrez une adresse courriel valide.",
        companyMax: "Gardez le nom de l'entreprise sous 190 caractères.",
        messageMin: "Dites-nous en un peu plus (au moins 10 caractères).",
        messageMax: "Gardez le message sous 5000 caractères.",
        fixFields: "Veuillez corriger les champs en surbrillance.",
        sending: "Envoi…",
        sent: "Merci - votre message est bien reçu. Nous répondons dans un jour ouvrable.",
        tooMany: "Trop de messages depuis cette connexion. Veuillez réessayer plus tard.",
        failed:
          "Nous n'avons pas pu envoyer le message juste maintenant. Veuillez réessayer ou écrire à hello@synbarq.ca.",
        network: "Problème de réseau - veuillez réessayer ou écrire à hello@synbarq.ca."
      }
    : {
        nameMin: "Enter your name (at least 2 characters).",
        nameMax: "Keep your name under 120 characters.",
        emailRequired: "Enter your email address.",
        emailInvalid: "Enter a valid email address.",
        companyMax: "Keep the company name under 190 characters.",
        messageMin: "Tell us a little more (at least 10 characters).",
        messageMax: "Keep the message under 5000 characters.",
        fixFields: "Please correct the highlighted fields.",
        sending: "Sending…",
        sent: "Thanks - your message is in. We reply within one business day.",
        tooMany: "Too many messages from this connection. Please try again later.",
        failed:
          "We could not send that just now. Please try again, or email hello@synbarq.ca.",
        network: "Network problem - please try again, or email hello@synbarq.ca."
      };

  // Mobile navigation
  var toggle = document.querySelector(".nav-toggle");
  var nav = document.getElementById("site-nav");
  if (toggle && nav) {
    toggle.addEventListener("click", function () {
      var open = nav.classList.toggle("is-open");
      toggle.setAttribute("aria-expanded", open ? "true" : "false");
    });
  }

  // Footer year
  document.querySelectorAll("[data-year]").forEach(function (el) {
    el.textContent = new Date().getFullYear();
  });

  // Contact form -> POST /api/contact.php (JSON, no page reload)
  var form = document.querySelector("[data-contact-form]");
  if (!form) {
    return;
  }

  var status = form.querySelector("[data-form-status]");
  var submit = form.querySelector('button[type="submit"]');
  var apiUrl = form.getAttribute("data-api") || "api/contact.php";

  var EMAIL = /^[^\s@]+@[^\s@]+\.[a-z]{2,}$/i;

  // Mirrors api/bootstrap.php Validate::contact so the visitor hears about mistakes before the round trip.
  var rules = {
    name: function (value) {
      if (value.length < 2) return T.nameMin;
      if (value.length > 120) return T.nameMax;
      return "";
    },
    email: function (value) {
      if (!value) return T.emailRequired;
      if (value.length > 190 || !EMAIL.test(value)) return T.emailInvalid;
      return "";
    },
    company: function (value) {
      if (value.length > 190) return T.companyMax;
      return "";
    },
    message: function (value) {
      if (value.length < 10) return T.messageMin;
      if (value.length > 5000) return T.messageMax;
      return "";
    }
  };

  function fieldOf(name) {
    return form.querySelector('[name="' + name + '"]');
  }

  function setFieldError(name, message) {
    var input = fieldOf(name);
    var slot = form.querySelector('[data-error-for="' + name + '"]');
    var wrap = input && input.closest(".field");
    if (slot) slot.textContent = message || "";
    if (wrap) wrap.classList.toggle("has-error", Boolean(message));
    if (input) {
      if (message) input.setAttribute("aria-invalid", "true");
      else input.removeAttribute("aria-invalid");
    }
  }

  function clearErrors() {
    Object.keys(rules).forEach(function (name) {
      setFieldError(name, "");
    });
  }

  function showStatus(message, kind) {
    if (!status) return;
    status.textContent = message;
    status.className = "form-status" + (kind ? " is-" + kind : "");
  }

  function validate() {
    var firstBad = null;
    Object.keys(rules).forEach(function (name) {
      var input = fieldOf(name);
      if (!input) return;
      var message = rules[name](input.value.trim());
      setFieldError(name, message);
      if (message && !firstBad) firstBad = input;
    });
    if (firstBad) firstBad.focus();
    return !firstBad;
  }

  // Re-check a field once it has been touched, so errors clear as the visitor types.
  Object.keys(rules).forEach(function (name) {
    var input = fieldOf(name);
    if (!input) return;
    input.addEventListener("blur", function () {
      if (input.value.trim() !== "" || input.getAttribute("aria-invalid") === "true") {
        setFieldError(name, rules[name](input.value.trim()));
      }
    });
  });

  form.addEventListener("submit", function (event) {
    event.preventDefault();
    showStatus("", "");

    if (!validate()) {
      showStatus(T.fixFields, "error");
      return;
    }

    var payload = {
      name: form.elements.name.value.trim(),
      email: form.elements.email.value.trim(),
      company: form.elements.company.value.trim(),
      message: form.elements.message.value.trim(),
      website: form.elements.website ? form.elements.website.value : ""
    };

    submit.disabled = true;
    submit.setAttribute("aria-busy", "true");
    showStatus(T.sending, "");

    fetch(apiUrl, {
      method: "POST",
      headers: { "Content-Type": "application/json", Accept: "application/json" },
      body: JSON.stringify(payload)
    })
      .then(function (response) {
        return response.json().catch(function () { return {}; }).then(function (body) {
          return { ok: response.ok, status: response.status, body: body };
        });
      })
      .then(function (result) {
        if (result.ok) {
          form.reset();
          clearErrors();
          showStatus(T.sent, "success");
          return;
        }

        var error = (result.body && result.body.error) || {};
        if (error.details) {
          Object.keys(error.details).forEach(function (name) {
            if (rules[name]) setFieldError(name, error.details[name][0]);
          });
        }
        if (result.status === 422) {
          showStatus(T.fixFields, "error");
          var bad = form.querySelector('[aria-invalid="true"]');
          if (bad) bad.focus();
        } else if (result.status === 429) {
          showStatus(T.tooMany, "error");
        } else {
          showStatus((error.message ? error.message + " " : "") + T.failed, "error");
        }
      })
      .catch(function () {
        showStatus(T.network, "error");
      })
      .then(function () {
        submit.disabled = false;
        submit.removeAttribute("aria-busy");
      });
  });
})();
