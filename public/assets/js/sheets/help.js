/* "How to read the numbers": explains every metric on screen in plain words. */
import { openSheet, ICON } from '../ui.js';

export function openHelp() {
  openSheet(`
  <div class="sheet__head">
    <h2 class="sheet__heading" id="sheetTitle">How to read the numbers</h2>
    <button class="icon-btn" type="button" data-action="close-sheet" aria-label="Close" data-autofocus>${ICON.close}</button>
  </div>
  <p class="muted">Every run card uses the same few numbers.</p>
  <dl class="legend">
    <div><dt>${ICON.route}Distance</dt><dd>How far the group runs, in kilometres.</dd></div>
    <div><dt>${ICON.pace}Pace</dt><dd>Minutes and seconds per kilometre. <b>5:30</b> means 5 min 30 s for each km. A <b>lower</b> number is <b>faster</b>. The range (for example 5:00–6:00) is the pace the group keeps.</dd></div>
    <div><dt>${ICON.level}Level</dt><dd><b>Beginner</b>: you can run 5 km without stopping. <b>Intermediate</b>: you run regularly and enjoy 8–10 km. <b>Advanced</b>: you train for races and like faster sessions.</dd></div>
    <div><dt>${ICON.users}Spots</dt><dd>Places left out of the total. The bar turns amber above 80% and red when the run is full.</dd></div>
    <div><dt>${ICON.target}Pace fit</dt><dd>A score from 0 to 100 for how well a run suits <i>you</i>: up to 50 points for pace, 30 for level and 20 for distance, based on what you set in Profile. <b>80+</b> is a great fit, <b>55+</b> a good stretch.</dd></div>
  </dl>
  <h3 class="legend__sub">In My Running</h3>
  <dl class="legend">
    <div><dt>${ICON.check}Joined</dt><dd>Runs you are registered for, upcoming and past, not counting cancelled ones.</dd></div>
    <div><dt>${ICON.flash}Attended</dt><dd>Runs where the organizer marked you present.</dd></div>
    <div><dt>${ICON.target}Attendance rate</dt><dd>Attended ÷ (attended + missed). Runs not checked yet do not count against you.</dd></div>
    <div><dt>${ICON.route}Km this month</dt><dd>Total distance of the runs you attended this calendar month.</dd></div>
  </dl>`);
}
