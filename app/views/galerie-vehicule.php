<?php if ($photos !== []): ?>
    <div class="galerie-voiture">
        <img id="photo-principale-vehicule" src="<?= e($photos[0]['chemin']) ?>"
            alt="<?= e($nomVehicule . ' — ' . ($photos[0]['legende'] ?: 'vue du véhicule')) ?>"
            class="photo-vehicule" width="1200" height="800">
        <?php if (count($photos) > 1): ?>
            <div class="d-flex gap-2 overflow-auto py-3" role="group" aria-label="Choisir une vue du véhicule">
                <?php foreach ($photos as $index => $vue): ?>
                    <button type="button" class="miniature-vehicule bg-white rounded p-1 flex-shrink-0"
                        style="border:2px solid <?= $index === 0 ? '#876326' : '#e8e2d8' ?>"
                        data-photo="<?= e($vue['chemin']) ?>"
                        data-description="<?= e($nomVehicule . ' — ' . ($vue['legende'] ?: 'vue ' . ($index + 1))) ?>"
                        aria-label="Afficher la photo <?= $index + 1 ?>"
                        aria-pressed="<?= $index === 0 ? 'true' : 'false' ?>">
                        <img src="<?= e($vue['chemin']) ?>" alt="" width="105" height="70"
                            loading="lazy" style="object-fit:cover;border-radius:3px">
                    </button>
                <?php endforeach; ?>
            </div>
            <script>
                document.querySelectorAll('.miniature-vehicule').forEach(function (bouton) {
                    bouton.addEventListener('click', function () {
                        const principale = document.getElementById('photo-principale-vehicule');
                        principale.src = bouton.dataset.photo;
                        principale.alt = bouton.dataset.description;
                        document.querySelectorAll('.miniature-vehicule').forEach(function (autre) {
                            const selectionne = autre === bouton;
                            autre.setAttribute('aria-pressed', selectionne ? 'true' : 'false');
                            autre.style.borderColor = selectionne ? '#876326' : '#e8e2d8';
                        });
                    });
                });
            </script>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="photo-attente">Photo à venir</div>
<?php endif; ?>
