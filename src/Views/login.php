<?php
declare(strict_types=1);
/** Login / create account page. All behaviour lives in assets/js/login.js. */
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#C8401F">
  <title>PaceMate · Log in</title>
  <link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="assets/css/app.css">
  <link rel="stylesheet" href="assets/css/redesign.css">
</head>
<body>
<main class="app auth">
  <div class="auth__hero" role="img" aria-label="PaceMate running route">
    <span class="auth__wordmark" aria-hidden="true">PaceMate</span>
    <svg class="auth__route" viewBox="0 0 400 180" aria-hidden="true" focusable="false">
      <path class="auth__route-shadow" d="M22 124 C72 124 64 66 116 66 S158 140 206 140 S252 46 294 46 S330 102 378 102"/>
      <path class="auth__route-line" d="M22 124 C72 124 64 66 116 66 S158 140 206 140 S252 46 294 46 S330 102 378 102"/>
      <circle class="auth__route-start" cx="22" cy="124" r="9"/>
      <circle class="auth__route-finish" cx="378" cy="102" r="9"/>
    </svg>
  </div>
  <section class="auth__panel" aria-labelledby="authTitle">
    <h1 id="authTitle">Welcome back</h1>
    <p class="muted" id="authSub">Log in to find group runs that fit your pace.</p>

    <div class="seg seg--full" role="group" aria-label="Log in or create account">
      <button type="button" class="seg__btn is-on" data-mode="login" aria-pressed="true">Log in</button>
      <button type="button" class="seg__btn" data-mode="register" aria-pressed="false">Create account</button>
    </div>

    <form id="authForm" novalidate>
      <div class="field" id="nameField" hidden>
        <label for="a-name">Name</label>
        <input id="a-name" name="name" autocomplete="name" maxlength="100">
        <p class="field__error" data-error-for="name"></p>
      </div>
      <div class="field" id="roleField" hidden>
        <label for="a-role">Account type</label>
        <select id="a-role" name="role">
          <option value="runner">Runner</option>
          <option value="organizer">Club organizer</option>
        </select>
        <p class="field__error" data-error-for="role"></p>
      </div>
      <div class="field" id="clubField" hidden>
        <label for="a-club">Club name</label>
        <input id="a-club" name="clubName" autocomplete="organization" maxlength="120">
        <p class="field__error" data-error-for="clubName"></p>
      </div>
      <div class="field">
        <label for="a-email">Email</label>
        <input id="a-email" name="email" type="email" autocomplete="email" inputmode="email" maxlength="255">
        <p class="field__error" data-error-for="email"></p>
      </div>
      <div class="field">
        <label for="a-pass">Password</label>
        <div class="pw">
          <input id="a-pass" name="password" type="password" autocomplete="current-password">
          <button type="button" id="pwToggle" aria-label="Show password">Show</button>
        </div>
        <p class="field__error" data-error-for="password"></p>
      </div>
      <p class="form__error" id="authError" role="alert"></p>
      <button class="btn btn--block btn--primary" id="authSubmit" type="submit">Log in</button>
    </form>

    <div class="demo">
      <p class="muted">Just looking? Try a demo account</p>
      <div class="demo__row">
        <button type="button" data-demo="ana.runner@example.com">Runner</button>
        <button type="button" data-demo="sofia.organizer@example.com">Organizer</button>
      </div>
    </div>
  </section>
</main>
<script type="module" src="assets/js/login.js"></script>
</body>
</html>
