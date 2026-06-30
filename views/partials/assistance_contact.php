<?php
/**
 * Shared assistance contact block — include on every respondent and admin page.
 *
 * Optional: $assistanceContactStyle (inline CSS for the wrapper)
 */

$assistanceStyle = isset($assistanceContactStyle) && is_string($assistanceContactStyle) && $assistanceContactStyle !== ''
    ? $assistanceContactStyle
    : null;
?>
<div class="aer-info-box aer-assistance-contact"<?= $assistanceStyle !== null ? ' style="' . htmlspecialchars($assistanceStyle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"' : '' ?>>
    Need assistance? Contact
    <a href="mailto:surveys@ae-research.com">surveys@ae-research.com</a>
</div>
