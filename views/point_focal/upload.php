<?php
// Ancienne page de téléversement : le formulaire est désormais une fenêtre
// de la page « Mes documents ». Les anciens liens y mènent directement.
header('Location: mes_documents.php#modal-ajouter-document');
exit();
