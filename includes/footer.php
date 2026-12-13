    </main>
    <footer class="footer">SPPU Grade Tracker · PHP + MySQL mini project · <?= e(termLabel()) ?></footer>
  </div>
</div>

<dialog id="confirmDlg" class="dlg">
  <form method="dialog">
    <h3 id="dlgTitle">Delete this record?</h3>
    <p id="dlgText" class="muted"></p>
    <div class="dlg-actions">
      <button value="cancel" class="btn">Keep it</button>
      <button value="ok" class="btn btn-danger-solid">Delete</button>
    </div>
  </form>
</dialog>
<script src="assets/js/app.js"></script>
</body>
</html>
