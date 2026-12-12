-- MySQL dump 10.13  Distrib 8.4.7, for Win64 (x86_64)
--
-- Host: 127.0.0.1    Database: MRRI
-- ------------------------------------------------------
-- Server version	8.4.7

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Dumping data for table `citoyens`
--

LOCK TABLES `citoyens` WRITE;
/*!40000 ALTER TABLE `citoyens` DISABLE KEYS */;
INSERT INTO `citoyens` VALUES ('ayden@gmail.com','homme','45_54','secteur_public','2026-11-04 11:32:01',NULL),('pierrotjokiassama@gmail.com','homme','18_24','etudiant','2026-11-04 11:34:22',NULL),('samajokiel@gmail.com','homme','25_34','autre','2026-11-04 11:29:18',NULL),('samoline@gmail.com','femme','35_44','secteur_prive','2026-11-04 11:56:43',NULL);
/*!40000 ALTER TABLE `citoyens` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Dumping data for table `contributions`
--

LOCK TABLES `contributions` WRITE;
/*!40000 ALTER TABLE `contributions` DISABLE KEYS */;
INSERT INTO `contributions` VALUES (1,6,'pierrotjokiassama@gmail.com','onjour,\r\n\r\nEn tant que jeune actif et étudiant, je salue cette initiative qui met enfin le doigt sur la complexité du parcours administratif lors du passage à la majorité. Aujourd\'hui, on a l\'impression de devoir jongler entre dix sites internet différents (CAF, impôts, université, mutuelle, etc.) sans aucune vision globale.\r\n\r\nConcernant le Volet 1 (Guichet unique) :\r\n\r\nL\'idée d\'un portail unifié est excellente, mais il faut aller plus loin qu\'un simple regroupement de liens. Il faudrait un système de \"dossier unique\" : lorsqu\'on change d\'adresse ou de situation, l\'information devrait se mettre à jour automatiquement auprès de toutes les institutions concernées (principe du Dites-le-nous une fois). De plus, l\'accès mobile (application ergonomique avec notifications) est indispensable pour toucher notre génération qui n\'utilise presque plus les ordinateurs portables au quotidien pour ce type de démarches.\r\n\r\nConcernant le Volet 2 (Conseils de la jeunesse) :\r\n\r\nCréer des espaces de délibération c\'est bien, mais il ne faut pas que ce soit des coquilles vides ou des chambres d\'enregistrement. Pour que les jeunes s\'impliquent vraiment, ces instances doivent être dotées d\'un vrai pouvoir de saisine et d\'un budget réel (type budget participatif fléché), avec l\'obligation pour le Ministère ou les collectivités de rendre des comptes publiquement sur les suites données à nos propositions.\r\n\r\nEn résumé : moins de paperasse, plus d\'interactivité et un réel impact sur les décisions politiques. Merci de nous donner la parole','validee','2026-10-12 10:28:15',NULL,NULL),(2,6,'samajokiel@gmail.com','En tant que jeune actif et étudiant, je salue cette initiative qui met enfin le doigt sur la complexité du parcours administratif lors du passage à la majorité. Aujourd\'hui, on a l\'impression de devoir jongler entre dix sites internet différents (CAF, impôts, université, mutuelle, etc.) sans aucune vision globale.','validee','2026-10-12 10:33:41',2,'2026-10-12 11:01:22'),(3,7,'pierrotjokiassama@gmail.com','L\'Association des Éditeurs de la Presse Numérique du Gabon (AEPNG) salue la démarche participative de la Haute Autorité de la Communication (HAC) visant à structurer le paysage de la presse en ligne.\r\n\r\nDans le cadre de cette consultation, nous soumettons trois recommandations majeures :\r\n\r\nStatut et Clarification : Il est indispensable d\'établir une distinction juridique stricte entre un média en ligne professionnel (disposant d\'une rédaction et d\'un directeur de publication) et un créateur de contenu indépendant sur les réseaux sociaux.\r\n\r\nModération des Commentaires : Concernant les espaces de réaction sur les sites d\'actualité, nous recommandons le maintien d\'une modération a posteriori. Nous proposons un délai de réactivité de 24 heures pour le retrait de contenus illicites après notification formelle.\r\n\r\nTransparence Publicitaire : L\'AEPNG soutient l\'obligation de faire figurer la mention claire « Contenu Sponsorisé » sur tout article ou reportage financé par un tiers.\r\n\r\nNous sollicitons également la mise en place de sessions de formation au fact-checking financées par le fonds d\'aide à la presse pour accompagner cette transition.','validee','2026-10-13 11:40:33',2,'2026-10-13 11:42:02'),(59,6,'pierrotjokiassama@gmail.com','je suis d\'accord','validee','2026-10-28 13:15:42',2,'2026-10-28 13:16:10'),(60,11,'pierrotjokiassama@gmail.com','Dans notre quartier, les coupures d\'eau se font souvent sans prévenir et peuvent durer 3 jours de suite. Le délai de préavis de 48 heures est une très bonne chose, mais à condition que l\'information arrive vraiment jusqu\'à nous. Tout le monde n\'a pas internet tout le temps ; l\'envoi d\'un SMS direct sur le téléphone portable est indispensable.\r\n\r\nConcernant le délai maximal de 12 heures sans eau, c\'est trop long pour une famille avec des enfants en bas âge si aucune solution de secours n\'est proposée. Je demande à ce que l\'ARSEE exige des camions-citernes de quartier dès 8 heures de coupure continue dans les zones non desservies.','validee','2026-11-04 11:27:41',2,'2026-11-04 11:32:23'),(61,11,'samajokiel@gmail.com','Nous saluons l\'initiative de l\'ARSEE pour cette consultation. Cependant, nous estimons que le projet doit aller plus loin sur deux aspects majeurs :\r\n\r\nSur la facturation sur estimation (Point 4) : La facturation forfaitaire abusive doit être sanctionnée par des pénalités financières versées directement au consommateur sous forme d\'avoir. L\'auto-relevé par application mobile est une bonne idée, mais il faut prévoir un numéro USSD gratuit pour ceux qui ont des téléphones basiques (non-smartphones).\r\n\r\nTransparence financière : En cas d\'interruption non planifiée dépassant 24 heures, l\'opérateur devrait appliquer automatiquement une réduction sur la redevance mensuelle d\'abonnement sur la facture suivante','validee','2026-11-04 11:29:18',2,'2026-11-17 17:14:45'),(62,11,'samoline@gmail.com','En tant que commerçante, les coupures d\'électricité impromptues et les baisses de tension me font perdre des millions de francs CFA en denrées congelées et gâtent mes congélateurs.\r\n\r\nSur le Point 3 (Indemnisation pour matériel endommagé) : la procédure actuelle est un parcours du combattant. L\'opérateur nous demande toujours des expertises techniques impossibles à fournir rapidement. L\'ARSEE doit fixer un délai maximal de 15 jours pour le remboursement sur présentation du devis de réparation d\'un technicien agréé. Si l\'opérateur ne répond pas en 15 jours, l\'indemnisation devrait être validée d\'office.','validee','2026-11-04 11:30:18',2,'2026-11-04 11:32:34'),(63,11,'ayden@gmail.com','Pour les structures de santé, une coupure d\'électricité ou d\'eau n\'est pas seulement une gêne, c\'est une question de vie ou de mort (maintien de la chaîne du froid des vaccins, bloc opératoire, laboratoires).\r\n\r\nNous demandons à l\'ARSEE d\'insérer une clause spécifique pour les infrastructures prioritaires (hôpitaux, cliniques, centres de santé) :\r\n\r\nPréavis individuel direct et obligatoire 72 heures à l\'avance.\r\n\r\nAssistance technique prioritaire de l\'opérateur pour le basculement ou l\'approvisionnement en carburant des groupes électrogènes de secours lors des coupures non planifiées du réseau général.','validee','2026-11-04 11:32:01',2,'2026-11-04 11:32:28');
/*!40000 ALTER TABLE `contributions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Dumping data for table `votes`
--

LOCK TABLES `votes` WRITE;
/*!40000 ALTER TABLE `votes` DISABLE KEYS */;
INSERT INTO `votes` VALUES (1,1,'samajokiel@gmail.com','pour','2026-10-12 10:34:39'),(3,3,'pierrotjokiassama@gmail.com','pour','2026-10-13 11:42:35'),(5,3,'samajokiel@gmail.com','contre','2026-10-13 11:42:56'),(9,3,'samoline@gmail.com','pour','2026-10-26 21:26:22'),(92,63,'pierrotjokiassama@gmail.com','pour','2026-11-04 11:33:59'),(93,60,'pierrotjokiassama@gmail.com','pour','2026-11-04 11:34:15'),(94,62,'pierrotjokiassama@gmail.com','pour','2026-11-04 11:34:22'),(95,63,'samoline@gmail.com','pour','2026-11-04 11:56:29'),(96,62,'samoline@gmail.com','contre','2026-11-04 11:56:43');
/*!40000 ALTER TABLE `votes` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-10 13:33:01
