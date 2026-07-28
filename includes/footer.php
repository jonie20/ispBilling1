<?php
$extraJs = $extraJs ?? [];
$cdnJs = $cdnJs ?? [];
?>
        </div><!-- /.content -->
    </div><!-- /.main -->
</div><!-- /.app-shell -->

<?php foreach ($cdnJs as $src): ?>
<script src="<?= htmlspecialchars($src, ENT_QUOTES) ?>"></script>
<?php endforeach; ?>
<script src="<?= APP_URL ?>/assets/js/app.js"></script>
<script src="<?= APP_URL ?>/assets/js/validation.js"></script>
<?php foreach ($extraJs as $js): ?>
<script src="<?= APP_URL ?>/assets/js/<?= htmlspecialchars($js, ENT_QUOTES) ?>"></script>
<?php endforeach; ?>
</body>
</html>
