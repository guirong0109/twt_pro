<?php
/**
 * Common Footer
 *
 * Closes the main content wrapper, displays the footer, and enables the
 * responsive navigation menu.
 */
?>
</main>

<footer class="site-footer">
    <div class="footer-container">
        <p class="footer-copyright">&copy; <?php echo date('Y'); ?> Digital Library - Book Reservation System. All rights reserved.</p>
        <p class="footer-enquiry">For enquiries, please contact the Digital Library administrator at <a href="mailto:library.support@digital-library.com">library.support@digital-library.com</a>.</p>
    </div>
</footer>

<script>
(function () {
    var btn = document.getElementById('navbarToggle');
    var links = document.getElementById('navbarLinks');
    if (btn && links) {
        btn.addEventListener('click', function () {
            links.classList.toggle('open');
        });
    }
})();
</script>

</body>
</html>
