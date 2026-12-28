<?php
declare(strict_types=1);

$js_page = $js_page ?? [];   // scripts propres à la page

$horaires = [
    'Lundi'    => '6h à 21h',
    'Mardi'    => '6h à 21h',
    'Mercredi' => '6h à 21h',
    'Jeudi'    => '6h à 21h',
    'Vendredi' => '6h à 21h',
    'Samedi'   => '6h à 21h',
    'Dimanche' => '6h à 12h',
];
?>
    <footer class="footer">
        <p class="footer__logo">FITZONE</p>
        <p>Dépasse tes limites, atteins tes objectifs</p>

        <address>
            8 bis Boulevard du Maréchal Foch, 49100 Angers<br>
            Téléphone : <a href="tel:+33201407541">02.01.40.75.41</a>
        </address>

        <table>
            <caption>Horaires d'ouverture</caption>
            <thead>
                <tr><th scope="col">Jour</th><th scope="col">Horaires</th></tr>
            </thead>
            <tbody>
                <?php foreach ($horaires as $jour => $heures): ?>
                    <tr><td><?= e($jour) ?></td><td><?= e($heures) ?></td></tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <p class="footer__copy">&copy; <?= date('Y') ?> FITZONE. Tous droits réservés.</p>
    </footer>

    <script src="assets/js/commun.js" defer></script>
    <?php foreach ($js_page as $script): ?>
        <script src="assets/js/<?= e($script) ?>" defer></script>
    <?php endforeach; ?>
</body>
</html>
