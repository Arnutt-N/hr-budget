-- MySQL dump 10.13  Distrib 8.4.3, for Win64 (x86_64)
--
-- Host: localhost    Database: hr_budget
-- ------------------------------------------------------
-- Server version	8.4.3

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
-- Current Database: `hr_budget`
--



-- Snapshot lineage. scripts/apply_migrations.php refuses to baseline a target
-- whose declared lineage differs from the constant it ships with, so a stale
-- dump cannot be silently marked as carrying migrations 001-093 (F3).
CREATE TABLE IF NOT EXISTS schema_snapshot_lineage (
  id tinyint NOT NULL PRIMARY KEY,
  snapshot varchar(128) NOT NULL,
  imported_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO schema_snapshot_lineage (id, snapshot) VALUES (1, 'hr_budget_only.sql@fiscal-p2');

--
-- Table structure for table `activities`
--

DROP TABLE IF EXISTS `activities`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `activities` (
  `id` int NOT NULL AUTO_INCREMENT,
  `project_id` int DEFAULT NULL,
  `parent_id` int DEFAULT NULL COMMENT 'FK: activities.id (Parent Activity)',
  `code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name_th` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name_en` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `fiscal_year` int DEFAULT '2568',
  `sort_order` int DEFAULT '0',
  `is_active` tinyint(1) DEFAULT '1',
  `deleted_at` timestamp NULL DEFAULT NULL COMMENT 'Soft delete',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` int DEFAULT NULL COMMENT 'ผู้สร้าง',
  `updated_by` int DEFAULT NULL COMMENT 'ผู้แก้ไขล่าสุด',
  `level` int DEFAULT '0' COMMENT 'Level: 0=Root, 1=Sub, 2=Sub-Sub',
  PRIMARY KEY (`id`),
  KEY `idx_project` (`project_id`),
  KEY `idx_fiscal_year` (`fiscal_year`),
  KEY `idx_activities_deleted` (`deleted_at`),
  KEY `idx_activities_parent` (`parent_id`),
  KEY `idx_activities_level` (`level`),
  CONSTRAINT `activities_ibfk_1` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE SET NULL,
  CONSTRAINT `activities_ibfk_parent` FOREIGN KEY (`parent_id`) REFERENCES `activities` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB AUTO_INCREMENT=46 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='กิจกรรม';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `activities`
--

LOCK TABLES `activities` WRITE;
/*!40000 ALTER TABLE `activities` DISABLE KEYS */;
INSERT INTO `activities` VALUES (31,21,NULL,'AC-c7c4d0','รายการค่าใช้จ่ายบุคลากรภาครัฐ',NULL,NULL,2569,0,1,NULL,'2026-01-01 07:47:26','2026-01-01 07:47:26',NULL,NULL,0),(32,22,NULL,'AC-6a15c2','การอำนวยการการด้านการบริหารจัดการให้แก่หน่วยงานในสังกัด',NULL,NULL,2569,0,1,NULL,'2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,0),(33,22,NULL,'AC-5521b3','การเสริมสร้างความร่วมมือกับประชาชมระหว่างประเทศด้านกฎหมายและกระบวนการยุติธรรม',NULL,NULL,2569,0,1,NULL,'2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,0),(34,22,NULL,'AC-1bb627','การขับเคลื่อนและเตรียมความพร้อมประเทศไทยสู่การเข้าเป็นภาคีญาสหประชาชาติว่าด้วยสัญญาซื้อขายสินค้าระหว่างประเทศ',NULL,NULL,2569,0,1,NULL,'2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,0),(35,22,NULL,'AC-683acd','การประชาสัมพันธ์สร้างการรับรู้ด้านกฎหมายและกระบวนการยุติธรรมแก่ประชาชน',NULL,NULL,2569,0,1,NULL,'2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,0),(36,23,NULL,'AC-9ad906','ส่งเสริมการอำนวยความยุติธรรมของกระทรวงยุติธรรมที่สอดคล้องกับวิถีชีวิตของประชาชนในพื้นที่จังหวัดชายแดนภาคใต้',NULL,NULL,2569,0,1,NULL,'2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,0),(37,24,NULL,'AC-0a392a','การพัฒนาระบบงานยุติธรรมและส่งเสริมให้ประชาชนเข้าถึงความเป็นธรรม',NULL,NULL,2569,0,1,NULL,'2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,0),(38,24,NULL,'AC-60665f','การให้ความช่วยเหลือประชาชนที่ไม่ได้รับความเป็นธรรม',NULL,NULL,2569,0,1,NULL,'2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,0),(39,25,NULL,'AC-db2d7c','การพัฒนากฎหมาย',NULL,NULL,2569,0,1,NULL,'2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,0),(40,26,NULL,'AC-ad8a5c','การขับเคลื่อนงานศูนย์ยุติธรรมชุมชน',NULL,NULL,2569,0,1,NULL,'2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,0),(41,26,NULL,'AC-528548','ส่งเสริม และสนับสนุน และสร้างความร่วมมือในการสร้างงาน สร้างอาชีพ เพื่อแก้ไขปัญหาการกระทำผิดซ้ำ',NULL,NULL,2569,0,1,NULL,'2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,0),(42,27,NULL,'AC-41198b','ส่งเสริมความปลอดภัยด้านการท่องเที่ยว',NULL,NULL,2569,0,1,NULL,'2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,0),(43,28,NULL,'AC-a6c3ad','การพัฒนาทักษะดิจิทัลสำหรับบุคลากรภาครัฐเพื่อการขับเคลื่อนรัฐบาลดิจิทัล',NULL,NULL,2569,0,1,NULL,'2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,0),(44,29,NULL,'AC-e5853f','สนับสนุนการดำเนินงานตามนโยบายการใช้คลาวด์เป็นหลัก (Cloud First Policy)',NULL,NULL,2569,0,1,NULL,'2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,0),(45,30,NULL,'AC-35963d','พัฒนาระบบบริหารเพื่อต่อต้านการทุจริตและส่งเสริมคุ้มครองจริยธรรม',NULL,NULL,2569,0,1,NULL,'2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,0);
/*!40000 ALTER TABLE `activities` ENABLE KEYS */;
UNLOCK TABLES;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50003 TRIGGER `trg_activities_check_circular_insert` BEFORE INSERT ON `activities` FOR EACH ROW BEGIN
    IF NEW.parent_id IS NOT NULL AND NEW.parent_id = 0 THEN 
         SET NEW.parent_id = NULL; 
    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50003 TRIGGER `trg_activities_check_circular_update` BEFORE UPDATE ON `activities` FOR EACH ROW BEGIN
    DECLARE current_parent INT;
    
    IF NEW.parent_id IS NOT NULL AND (OLD.parent_id IS NULL OR NEW.parent_id != OLD.parent_id) THEN
        IF NEW.parent_id = NEW.id THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Error: Activity cannot be its own parent.';
        END IF;
        
        SET current_parent = NEW.parent_id;
        
        WHILE current_parent IS NOT NULL DO
            IF current_parent = NEW.id THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Error: Circular reference detected in activity hierarchy.';
            END IF;
            
            SELECT parent_id INTO current_parent FROM activities WHERE id = current_parent;
            IF current_parent = 0 THEN SET current_parent = NULL; END IF;
        END WHILE;
    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `activity_logs`
--

DROP TABLE IF EXISTS `activity_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `activity_logs` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `action` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `details` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `ip_address` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_activity_logs_user_id` (`user_id`),
  CONSTRAINT `fk_activity_logs_user_id` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=170 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `activity_logs`
--

LOCK TABLES `activity_logs` WRITE;
/*!40000 ALTER TABLE `activity_logs` DISABLE KEYS */;
INSERT INTO `activity_logs` VALUES (1,2,'logout','User logged out','::1','2025-12-14 05:16:17'),(2,2,'logout','User logged out','::1','2025-12-14 05:17:28'),(3,2,'logout','User logged out','::1','2025-12-14 05:19:11'),(4,2,'logout','User logged out','::1','2025-12-14 05:25:53'),(5,2,'login','User logged in successfully','::1','2025-12-14 05:28:27'),(6,2,'logout','User logged out','::1','2025-12-14 05:29:10'),(7,2,'login','User logged in successfully','::1','2025-12-14 05:29:12'),(8,2,'logout','User logged out','::1','2025-12-14 07:02:05'),(9,2,'login','User logged in successfully','::1','2025-12-14 07:02:09'),(10,2,'logout','User logged out','::1','2025-12-14 07:21:31'),(11,2,'login','User logged in successfully','::1','2025-12-14 09:56:06'),(12,2,'logout','User logged out','::1','2025-12-14 10:38:32'),(13,2,'login','User logged in successfully','::1','2025-12-14 10:38:34'),(14,2,'logout','User logged out','::1','2025-12-14 11:31:19'),(15,2,'login','User logged in successfully','::1','2025-12-14 11:31:22'),(16,2,'login','User logged in successfully','::1','2025-12-14 13:32:28'),(17,2,'logout','User logged out','::1','2025-12-14 14:18:21'),(18,2,'login','User logged in successfully','::1','2025-12-14 14:18:23'),(19,2,'login','User logged in successfully','::1','2025-12-14 16:18:41'),(20,2,'logout','User logged out','::1','2025-12-14 17:28:55'),(21,2,'login','User logged in successfully','::1','2025-12-14 17:29:01'),(22,2,'login','User logged in successfully','::1','2025-12-14 19:33:14'),(23,2,'logout','User logged out','::1','2025-12-14 19:48:21'),(24,2,'login','User logged in successfully','::1','2025-12-14 19:48:23'),(25,2,'logout','User logged out','::1','2025-12-14 20:01:26'),(26,2,'login','User logged in successfully','::1','2025-12-14 20:01:28'),(27,2,'logout','User logged out','::1','2025-12-14 21:38:27'),(28,2,'login','User logged in successfully','::1','2025-12-14 21:38:29'),(29,2,'login','User logged in successfully','::1','2025-12-16 00:10:36'),(30,2,'logout','User logged out','::1','2025-12-16 00:11:39'),(31,2,'login','User logged in successfully','::1','2025-12-16 00:12:47'),(32,2,'login','User logged in successfully','::1','2025-12-17 13:15:58'),(33,2,'login','User logged in successfully','::1','2025-12-17 15:05:50'),(34,2,'login','User logged in successfully','::1','2025-12-17 15:06:05'),(35,2,'login','User logged in successfully','::1','2025-12-17 17:20:36'),(36,189,'login','User logged in via ThaID (Mock)','::1','2025-12-18 11:30:52'),(37,2,'login','User logged in successfully','::1','2025-12-18 11:53:05'),(38,2,'login','User logged in successfully','::1','2025-12-18 13:57:17'),(39,2,'login','User logged in successfully','::1','2025-12-18 14:15:07'),(40,2,'login','User logged in successfully','::1','2025-12-18 16:42:02'),(41,2,'login','User logged in successfully','::1','2025-12-18 17:01:58'),(42,2,'login','User logged in successfully','::1','2025-12-19 09:44:22'),(43,2,'login','User logged in successfully','::1','2025-12-19 11:28:41'),(44,2,'login','User logged in successfully','::1','2025-12-19 11:51:18'),(45,189,'login','User logged in via ThaID (Mock)','::1','2025-12-19 14:01:37'),(46,2,'login','User logged in successfully','::1','2025-12-19 14:03:04'),(47,2,'login','User logged in successfully','::1','2025-12-19 16:09:28'),(48,2,'login','User logged in successfully','::1','2025-12-19 16:09:54'),(49,2,'login','User logged in successfully','::1','2025-12-20 01:28:31'),(50,2,'login','User logged in successfully','::1','2025-12-20 03:51:02'),(51,2,'login','User logged in successfully','::1','2025-12-20 04:06:28'),(52,2,'logout','User logged out','::1','2025-12-20 04:13:59'),(53,2,'login','User logged in successfully','::1','2025-12-20 04:14:01'),(54,2,'logout','User logged out','::1','2025-12-20 04:14:07'),(55,2,'login','User logged in successfully','::1','2025-12-20 04:14:16'),(56,2,'login','User logged in successfully','::1','2025-12-20 06:11:46'),(57,2,'login','User logged in successfully','::1','2025-12-20 06:14:48'),(58,2,'login','User logged in successfully','::1','2025-12-20 08:37:27'),(59,2,'login','User logged in successfully','::1','2025-12-21 03:14:21'),(60,2,'login','User logged in successfully','::1','2025-12-21 03:22:31'),(61,2,'login','User logged in successfully','127.0.0.1','2025-12-21 06:57:17'),(62,189,'login','User logged in via ThaID (Mock)','::1','2025-12-22 00:44:10'),(63,189,'logout','User logged out','::1','2025-12-22 01:51:24'),(64,189,'login','User logged in via ThaID (Mock)','::1','2025-12-22 01:51:38'),(65,189,'logout','User logged out','::1','2025-12-22 01:52:12'),(66,2,'login','User logged in successfully','127.0.0.1','2025-12-23 15:49:24'),(67,2,'login','User logged in successfully','127.0.0.1','2025-12-24 11:54:33'),(68,2,'login','User logged in successfully','127.0.0.1','2025-12-25 14:10:22'),(69,2,'login','User logged in successfully','127.0.0.1','2025-12-25 14:50:03'),(70,2,'login','User logged in successfully','127.0.0.1','2025-12-27 05:48:58'),(71,2,'login','User logged in successfully','::1','2025-12-27 06:26:08'),(72,2,'login','User logged in successfully','::1','2025-12-27 08:27:31'),(73,2,'login','User logged in successfully','::1','2025-12-27 11:30:33'),(74,2,'login','User logged in successfully','::1','2025-12-28 05:31:37'),(75,2,'login','User logged in successfully','::1','2025-12-29 06:34:28'),(76,2,'login','User logged in successfully','::1','2025-12-29 08:51:26'),(77,2,'login','User logged in successfully','::1','2025-12-29 12:01:20'),(78,2,'login','User logged in successfully','::1','2025-12-29 12:34:54'),(79,2,'login','User logged in successfully','::1','2025-12-29 16:38:56'),(80,2,'login','User logged in successfully','::1','2025-12-29 18:05:40'),(81,2,'login','User logged in successfully','::1','2025-12-30 14:41:13'),(82,2,'login','User logged in successfully','::1','2025-12-31 07:39:03'),(83,2,'logout','User logged out','::1','2025-12-31 07:40:09'),(84,2,'login','User logged in successfully','::1','2025-12-31 07:40:38'),(85,2,'login','User logged in successfully','::1','2025-12-31 09:47:08'),(86,2,'login','User logged in successfully','::1','2025-12-31 10:53:26'),(87,2,'logout','User logged out','::1','2025-12-31 11:05:17'),(88,2,'login','User logged in successfully','::1','2025-12-31 11:18:02'),(89,2,'login','User logged in successfully','::1','2025-12-31 11:48:03'),(90,2,'login','User logged in successfully','::1','2025-12-31 14:27:28'),(91,2,'login','User logged in successfully','::1','2025-12-31 16:28:29'),(92,2,'login','User logged in successfully','::1','2026-01-01 06:29:10'),(93,2,'login','User logged in successfully','::1','2026-01-01 08:35:25'),(94,2,'login','User logged in successfully','::1','2026-01-01 09:58:12'),(95,2,'login','User logged in successfully','::1','2026-01-02 07:10:07'),(96,2,'login','User logged in successfully','::1','2026-01-02 07:10:20'),(97,2,'login','User logged in successfully','::1','2026-01-02 09:59:56'),(98,2,'login','User logged in successfully','::1','2026-01-02 13:42:48'),(99,189,'login','User logged in via ThaID (Mock)','127.0.0.1','2026-01-02 16:55:28'),(100,2,'login','User logged in successfully','::1','2026-01-02 17:10:15'),(101,2,'login','User logged in successfully','::1','2026-01-03 15:06:53'),(102,2,'logout','User logged out','::1','2026-01-03 15:17:20'),(103,2,'login','User logged in successfully','::1','2026-01-03 15:17:25'),(104,2,'login','User logged in successfully','::1','2026-01-03 17:22:01'),(105,2,'login','User logged in successfully','::1','2026-01-03 22:31:51'),(106,2,'login','User logged in successfully','::1','2026-01-04 10:54:51'),(107,2,'login','User logged in successfully','::1','2026-01-04 12:55:02'),(108,2,'login','User logged in successfully','::1','2026-01-04 15:30:55'),(109,2,'login','User logged in successfully','::1','2026-01-04 17:35:41'),(110,2,'login','User logged in successfully','::1','2026-01-04 18:19:38'),(111,2,'login','User logged in successfully','::1','2026-01-04 20:21:15'),(112,2,'login','User logged in successfully','::1','2026-01-05 14:06:31'),(113,2,'logout','User logged out','::1','2026-01-05 14:07:08'),(114,2,'login','User logged in successfully','::1','2026-01-05 14:07:30'),(115,2,'logout','User logged out','::1','2026-01-05 15:27:48'),(116,2,'login','User logged in successfully','::1','2026-01-05 15:27:53'),(117,2,'login','User logged in successfully','::1','2026-01-06 01:40:57'),(118,2,'login','User logged in successfully','::1','2026-01-06 11:44:31'),(119,2,'login','User logged in successfully','::1','2026-01-06 13:43:59'),(120,2,'login','User logged in successfully','::1','2026-01-06 15:57:20'),(121,2,'login','User logged in successfully','::1','2026-01-06 16:09:37'),(122,2,'login','User logged in successfully','::1','2026-01-06 18:25:45'),(123,2,'login','User logged in successfully','127.0.0.1','2026-01-07 11:52:49'),(124,2,'login','User logged in successfully','::1','2026-01-07 20:28:10'),(125,2,'login','User logged in successfully','::1','2026-01-07 22:34:54'),(126,2,'login','User logged in successfully','::1','2026-01-08 00:37:30'),(127,2,'login','User logged in successfully','::1','2026-01-08 10:44:51'),(128,2,'login','User logged in successfully','::1','2026-01-08 14:26:10'),(129,2,'login','User logged in successfully','::1','2026-01-09 12:13:18'),(130,2,'login','User logged in successfully','::1','2026-01-09 21:25:19'),(131,2,'login','User logged in successfully','::1','2026-01-10 03:17:17'),(132,2,'login','User logged in successfully','::1','2026-01-10 08:02:31'),(133,2,'login','User logged in successfully','::1','2026-01-10 09:22:26'),(134,2,'login','User logged in successfully','::1','2026-01-10 10:38:58'),(135,2,'login','User logged in successfully','::1','2026-01-10 11:48:34'),(136,2,'login','User logged in successfully','::1','2026-01-10 12:53:03'),(137,2,'login','User logged in successfully','::1','2026-01-10 14:59:15'),(138,2,'login','User logged in successfully','::1','2026-01-11 03:25:25'),(139,2,'login','User logged in successfully','::1','2026-01-11 04:11:14'),(140,2,'login','User logged in successfully','::1','2026-01-11 05:52:45'),(141,2,'login','User logged in successfully','::1','2026-01-11 12:26:34'),(142,2,'login','User logged in successfully','::1','2026-01-11 14:26:37'),(143,2,'login','User logged in successfully','::1','2026-01-11 14:56:48'),(144,2,'login','User logged in successfully','::1','2026-01-11 16:26:47'),(145,2,'login','User logged in successfully','::1','2026-01-12 10:39:14'),(146,2,'logout','User logged out','::1','2026-01-12 12:29:19'),(147,2,'login','User logged in successfully','::1','2026-01-12 12:29:24'),(148,2,'login','User logged in successfully','::1','2026-01-12 14:52:12'),(149,2,'login','User logged in successfully','::1','2026-01-12 16:58:55'),(150,2,'login','User logged in successfully','::1','2026-01-13 11:35:40'),(151,2,'logout','User logged out','::1','2026-01-13 12:50:05'),(152,2,'login','User logged in successfully','::1','2026-01-13 12:50:07'),(153,2,'logout','User logged out','::1','2026-01-13 13:56:10'),(154,2,'login','User logged in successfully','::1','2026-01-13 13:56:12'),(155,2,'login','User logged in successfully','::1','2026-01-13 17:23:39'),(156,2,'logout','User logged out','::1','2026-01-13 17:24:14'),(157,2,'login','User logged in successfully','::1','2026-01-13 17:24:45'),(158,2,'login','User logged in successfully','::1','2026-01-14 10:48:29'),(159,2,'logout','User logged out','::1','2026-01-14 11:16:23'),(160,2,'login','User logged in successfully','::1','2026-01-14 11:16:25'),(161,2,'login','User logged in successfully','::1','2026-01-15 13:20:35'),(162,2,'login','User logged in successfully','::1','2026-01-15 15:22:20'),(163,2,'login','User logged in successfully','::1','2026-01-15 17:34:24'),(164,2,'login','User logged in successfully','::1','2026-01-16 12:06:51'),(165,2,'login','User logged in successfully','::1','2026-01-16 14:24:46'),(166,2,'login','User logged in successfully','::1','2026-01-16 16:36:52'),(167,2,'login','User logged in successfully','::1','2026-01-17 02:12:06'),(168,2,'login','User logged in successfully','::1','2026-01-17 03:06:54'),(169,2,'login','User logged in successfully','::1','2026-01-17 03:12:10');
/*!40000 ALTER TABLE `activity_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `allowance_rates`
--

DROP TABLE IF EXISTS `allowance_rates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `allowance_rates` (
  `id` int NOT NULL AUTO_INCREMENT,
  `allowance_type_id` int NOT NULL COMMENT 'FK: allowance_types.id',
  `level_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'ระดับตำแหน่ง — NULL = ทุกระดับ',
  `line_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'สายงาน — NULL = ทุกสาย',
  `amount` decimal(12,2) DEFAULT NULL COMMENT 'จำนวนเงิน (ความหมายตาม rate_kind ของ type)',
  `percent` decimal(6,3) DEFAULT NULL COMMENT 'ถ้า type.basis=percent_of_salary เช่น 10.000 = 10%',
  `derives_from_type_id` int DEFAULT NULL COMMENT 'FK: allowance_types.id — จำนวนเงิน = ของ type นั้นในตำแหน่งเดียวกัน',
  `fallback_amount` decimal(12,2) DEFAULT NULL COMMENT 'ใช้เมื่อ derives_from ไม่มี/เป็น 0 — NULL = ไม่มีพื้น → 0',
  `effective_from` date NOT NULL COMMENT 'วันเริ่มมีผลของอัตรา',
  `effective_to` date DEFAULT NULL COMMENT 'NULL = มีผลถึงปัจจุบัน',
  `doc_no` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'เลขที่คำสั่ง/ประกาศที่กำหนดอัตรา',
  `is_active` tinyint(1) DEFAULT '1',
  `deleted_at` timestamp NULL DEFAULT NULL COMMENT 'Soft delete',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` int DEFAULT NULL COMMENT 'ผู้สร้าง',
  `updated_by` int DEFAULT NULL COMMENT 'ผู้แก้ไขล่าสุด',
  PRIMARY KEY (`id`),
  KEY `idx_allowance_rates_lookup` (`allowance_type_id`,`level_code`,`line_code`,`effective_from`),
  KEY `idx_allowance_rates_derives_from` (`derives_from_type_id`),
  KEY `idx_allowance_rates_deleted` (`deleted_at`),
  CONSTRAINT `fk_allowance_rates_derives_from` FOREIGN KEY (`derives_from_type_id`) REFERENCES `allowance_types` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_allowance_rates_type` FOREIGN KEY (`allowance_type_id`) REFERENCES `allowance_types` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='อัตราเงินเพิ่มรายระดับ/สายงาน+ช่วงเวลา — ไม่มีแถว = ไม่มีสิทธิ์';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `allowance_rates`
--

LOCK TABLES `allowance_rates` WRITE;
/*!40000 ALTER TABLE `allowance_rates` DISABLE KEYS */;
/*!40000 ALTER TABLE `allowance_rates` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `allowance_types`
--

DROP TABLE IF EXISTS `allowance_types`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `allowance_types` (
  `id` int NOT NULL AUTO_INCREMENT,
  `code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'รหัส เช่น POSITION_ALLOWANCE, KHN, HOUSE_RENT',
  `name_th` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'ชื่อเต็มภาษาไทย',
  `short_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'ชื่อย่อ เช่น พ.ต.ก.',
  `expense_item_id` int DEFAULT NULL COMMENT 'FK: expense_items.id — สะพานเข้าโครงงบเดิม',
  `scope` enum('position','personal') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'position' COMMENT 'ข้อเท็จจริง: สิทธิ์ผูกกับตำแหน่ง หรือสถานการณ์ส่วนตัว',
  `vacant_eligible` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'นโยบาย: อัตราว่างนับเงินเพิ่มนี้ไหม — คนละเรื่องกับ scope',
  `report_scope` set('personnel','operating') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'personnel' COMMENT 'แกนบริหาร: รายงานรวมกับก้อนไหน — ห้ามใช้ลงเอกสารราชการ',
  `basis` enum('flat','percent_of_salary','by_level','derived') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'flat' COMMENT 'รูปแบบการคำนวณ — derived = อ้างอิง type อื่น (ค.ต.น.)',
  `rate_kind` enum('exact','ceiling') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'exact' COMMENT 'exact=จ่ายแน่นอน · ceiling=เพดานตรวจสอบ (ห้ามบวกเป็นงบ)',
  `budget_basis` enum('establishment','actuals','manual') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'establishment' COMMENT 'ตั้งงบจากอัตรากำลัง · snapshot ผู้รับ · ผู้ใช้กรอกก้อน',
  `legal_ref` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'ระเบียบ/ประกาศที่ให้อำนาจ',
  `is_active` tinyint(1) DEFAULT '1',
  `deleted_at` timestamp NULL DEFAULT NULL COMMENT 'Soft delete',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` int DEFAULT NULL COMMENT 'ผู้สร้าง',
  `updated_by` int DEFAULT NULL COMMENT 'ผู้แก้ไขล่าสุด',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_allowance_types_code` (`code`),
  KEY `idx_allowance_types_expense_item` (`expense_item_id`),
  KEY `idx_allowance_types_scope` (`scope`),
  KEY `idx_allowance_types_deleted` (`deleted_at`),
  CONSTRAINT `fk_allowance_types_expense_item` FOREIGN KEY (`expense_item_id`) REFERENCES `expense_items` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='แคตตาล็อกเงินเพิ่ม — ทุกเกณฑ์เป็นข้อมูล แก้ด้วย UPDATE ไม่ใช่แก้โค้ด';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `allowance_types`
--

LOCK TABLES `allowance_types` WRITE;
/*!40000 ALTER TABLE `allowance_types` DISABLE KEYS */;
INSERT INTO `allowance_types` VALUES (1,'POSITION_ALLOWANCE','เงินประจำตำแหน่ง','เงินประจำตำแหน่ง',5,'position',1,'personnel','by_level','exact','establishment',NULL,1,NULL,'2026-08-15 09:14:18','2026-08-15 09:14:18',NULL,NULL),(2,'KHN','ค่าตอบแทนนอกเหนือจากเงินเดือน','ค.ต.น.',12,'position',1,'personnel','derived','exact','establishment',NULL,1,NULL,'2026-08-15 09:14:18','2026-08-15 09:14:18',NULL,NULL),(3,'PTK','เงิน พ.ต.ก. (นิติกร)','พ.ต.ก.',18,'position',0,'personnel','flat','exact','establishment','ต้องผ่านการประเมินรายบุคคล — อัตราว่างไม่นับ',1,NULL,'2026-08-15 09:14:18','2026-08-15 09:14:18',NULL,NULL),(4,'PPD','เงิน พ.พ.ด. (พัสดุ)','พ.พ.ด.',19,'position',0,'personnel','flat','exact','establishment','ต้องได้รับแต่งตั้งเป็นเจ้าหน้าที่พัสดุรายบุคคล — อัตราว่างไม่นับ',1,NULL,'2026-08-15 09:14:18','2026-08-15 09:14:18',NULL,NULL),(5,'PSR','เงิน พ.ส.ร. (การสู้รบ)','พ.ส.ร.',20,'personal',0,'personnel','flat','exact','manual','สิทธิ์ติดตัวบุคคล (ทหารผ่านศึก) — อนุมานจากอัตรากำลังไม่ได้',1,NULL,'2026-08-15 09:14:18','2026-08-15 09:14:18',NULL,NULL),(6,'SPP','เงิน สปพ. (พื้นที่พิเศษ)','สปพ.',21,'position',1,'personnel','flat','exact','establishment','ตัดสินจากที่ตั้งหน่วยงาน — อัตราว่างในพื้นที่นั้นเข้าเกณฑ์',1,NULL,'2026-08-15 09:14:18','2026-08-15 09:14:18',NULL,NULL),(7,'HOUSE_RENT','ค่าเช่าบ้าน','ค่าเช่าบ้าน',35,'personal',0,'personnel,operating','flat','ceiling','actuals','จ่ายตามจริงไม่เกินเพดานตามระดับ — ห้ามบวกเพดานเป็นงบ',1,NULL,'2026-08-15 09:14:18','2026-08-15 09:14:18',NULL,NULL);
/*!40000 ALTER TABLE `allowance_types` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `approval_levels`
--

DROP TABLE IF EXISTS `approval_levels`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `approval_levels` (
  `id` int NOT NULL AUTO_INCREMENT,
  `level` int NOT NULL COMMENT 'ลำดับขั้น 1..n',
  `code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name_th` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `role_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'บทบาทที่อนุมัติขั้นนี้ (อ้าง roles.code)',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_approval_level` (`level`),
  UNIQUE KEY `uq_approval_code` (`code`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='สายอนุมัติหลายขั้น';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `approval_levels`
--

LOCK TABLES `approval_levels` WRITE;
/*!40000 ALTER TABLE `approval_levels` DISABLE KEYS */;
INSERT INTO `approval_levels` VALUES (1,1,'division','อนุมัติระดับกอง','approver_division',1,'2026-06-17 17:32:41'),(2,2,'department','อนุมัติระดับกรม','approver_department',1,'2026-06-17 17:32:41'),(3,3,'ministry','อนุมัติระดับกระทรวง','approver_ministry',1,'2026-06-17 17:32:41');
/*!40000 ALTER TABLE `approval_levels` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `approval_settings`
--

DROP TABLE IF EXISTS `approval_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `approval_settings` (
  `id` int NOT NULL AUTO_INCREMENT,
  `setting_key` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_enabled` tinyint(1) DEFAULT '0' COMMENT '0=Disabled, 1=Enabled',
  `updated_by` int DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `setting_key` (`setting_key`),
  KEY `updated_by` (`updated_by`),
  CONSTRAINT `approval_settings_ibfk_1` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `approval_settings`
--

LOCK TABLES `approval_settings` WRITE;
/*!40000 ALTER TABLE `approval_settings` DISABLE KEYS */;
INSERT INTO `approval_settings` VALUES (1,'budget_request_approval',0,NULL,'2026-01-15 21:54:45');
/*!40000 ALTER TABLE `approval_settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `approvers`
--

DROP TABLE IF EXISTS `approvers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `approvers` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `org_id` int NOT NULL,
  `is_active` tinyint(1) DEFAULT '1',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_approver` (`user_id`,`org_id`),
  KEY `org_id` (`org_id`),
  CONSTRAINT `approvers_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `approvers_ibfk_2` FOREIGN KEY (`org_id`) REFERENCES `organizations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `approvers`
--

LOCK TABLES `approvers` WRITE;
/*!40000 ALTER TABLE `approvers` DISABLE KEYS */;
/*!40000 ALTER TABLE `approvers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `budget_allocations`
--

DROP TABLE IF EXISTS `budget_allocations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `budget_allocations` (
  `id` int NOT NULL AUTO_INCREMENT,
  `fiscal_year` int NOT NULL COMMENT 'ปีงบประมาณ',
  `plan_id` int NOT NULL COMMENT 'FK: budget_plans',
  `category_id` int DEFAULT NULL COMMENT 'FK: budget_categories (Optional, can derive from item)',
  `item_id` int DEFAULT NULL COMMENT 'FK: budget_category_items',
  `activity_id` int DEFAULT NULL,
  `organization_id` int DEFAULT NULL,
  `allocated_pba` decimal(15,2) DEFAULT '0.00' COMMENT 'งบ พรบ.',
  `allocated_received` decimal(15,2) DEFAULT '0.00' COMMENT 'งบจัดสรร (ได้รับจริง)',
  `transfer_in` decimal(15,2) DEFAULT '0.00' COMMENT 'โอนเข้า',
  `transfer_out` decimal(15,2) DEFAULT '0.00' COMMENT 'โอนออก',
  `net_budget` decimal(15,2) DEFAULT '0.00' COMMENT 'งบสุทธิ (จัดสรร + โอนเข้า - โอนออก)',
  `disbursed` decimal(15,2) DEFAULT '0.00' COMMENT 'เบิกจ่ายจริง',
  `po_commitment` decimal(15,2) DEFAULT '0.00' COMMENT 'ใบสั่งซื้อ/สัญญา (PO)',
  `pending_approval` decimal(15,2) DEFAULT '0.00' COMMENT 'ขออนุมัติหลักการ (จองงบ)',
  `remaining` decimal(15,2) DEFAULT '0.00' COMMENT 'คงเหลือ (Net - Disbursed - PO - Pending)',
  `status` enum('active','closed','frozen') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'active',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_fiscal_year` (`fiscal_year`),
  KEY `idx_plan_id` (`plan_id`),
  KEY `idx_item_id` (`item_id`),
  KEY `fk_budget_allocations_category_id` (`category_id`),
  KEY `fk_budget_allocations_activity_id` (`activity_id`),
  KEY `fk_budget_allocations_organization_id` (`organization_id`),
  CONSTRAINT `fk_budget_allocations_activity_id` FOREIGN KEY (`activity_id`) REFERENCES `activities` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_budget_allocations_category_id` FOREIGN KEY (`category_id`) REFERENCES `budget_categories` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_budget_allocations_item_id` FOREIGN KEY (`item_id`) REFERENCES `budget_category_items` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_budget_allocations_organization_id` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_budget_allocations_plan_id` FOREIGN KEY (`plan_id`) REFERENCES `plans` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `budget_allocations`
--

LOCK TABLES `budget_allocations` WRITE;
/*!40000 ALTER TABLE `budget_allocations` DISABLE KEYS */;
/*!40000 ALTER TABLE `budget_allocations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `budget_categories`
--

DROP TABLE IF EXISTS `budget_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `budget_categories` (
  `id` int NOT NULL AUTO_INCREMENT,
  `code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name_th` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `parent_id` int DEFAULT NULL,
  `level` int NOT NULL,
  `sort_order` int DEFAULT '0',
  `is_active` tinyint(1) DEFAULT '1',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `is_plan` tinyint(1) DEFAULT '0',
  `plan_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  KEY `idx_code` (`code`),
  KEY `idx_parent_id` (`parent_id`),
  KEY `idx_level` (`level`),
  KEY `idx_budget_categories_code_path` (`code`,`parent_id`,`level`),
  CONSTRAINT `budget_categories_ibfk_1` FOREIGN KEY (`parent_id`) REFERENCES `budget_categories` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=22 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `budget_categories`
--

LOCK TABLES `budget_categories` WRITE;
/*!40000 ALTER TABLE `budget_categories` DISABLE KEYS */;
INSERT INTO `budget_categories` VALUES (1,'1','งบบุคลากร','Personnel Budget','ค่าใช้จ่ายเกี่ยวกับบุคลากร เงินเดือน และค่าจ้าง',21,1,1,1,'2025-12-12 14:52:00','2025-12-15 17:11:49',0,NULL),(2,'1.1','เงินเดือน','Salaries','เงินเดือนและค่าตอบแทนประจำ',1,2,1,1,'2025-12-12 14:52:00','2025-12-12 14:52:00',0,NULL),(3,'1.2','ค่าจ้างประจำ','Regular Wages','ค่าจ้างประจำและค่าตอบแทนอื่นๆ',1,2,2,1,'2025-12-12 14:52:00','2025-12-12 14:52:00',0,NULL),(4,'1.1.1','เงินหรือที่เรียกเป็นอย่างอื่น','Salary Components','อัตราเงินเดือนและค่าจ้าง',2,3,1,1,'2025-12-12 14:52:00','2025-12-12 14:52:00',0,NULL),(5,'1.1.2','เงินอื่นที่จ่ายควบกับเงินเดือน','Other Salary Components','เงินเพิ่ม ค่าตอบแทนพิเศษอื่นๆ',2,3,2,1,'2025-12-12 14:52:00','2025-12-12 14:52:00',0,NULL),(6,'1.1.1.1','อัตราเดิม','Original Rates','อัตราเงินเดือนเดิม',3,4,1,1,'2025-12-12 14:52:00','2025-12-12 14:52:00',0,NULL),(7,'1.1.1.2','อัตราใหม่','New Rates','อัตราเงินเดือนใหม่',3,4,2,1,'2025-12-12 14:52:00','2025-12-12 14:52:00',0,NULL),(8,'1.1.2.1','เงินประจำตำแหน่ง รวม','Position Allowances - Total','เงินประจำตำแหน่งทุกประเภท',4,4,1,1,'2025-12-12 14:52:00','2025-12-12 14:52:00',0,NULL),(9,'1.1.2.2','ค่าตอบแทนเท่ากับเงินประจำตำแหน่ง','Position Compensation','ค่าตอบแทนตำแหน่งต่างๆ',4,4,2,1,'2025-12-12 14:52:00','2025-12-12 14:52:00',0,NULL),(10,'1.1.2.3','เงินช่วยเหลือการครองชีพข้าราชการระดับต้น','Cost of Living Allowance','เงินช่วยเหลือการครองชีพ',4,4,3,1,'2025-12-12 14:52:00','2025-12-12 14:52:00',0,NULL),(11,'1.1.2.4','เงิน พ.ต.ก.','Legal Position Allowance','เงินเพิ่มตำแหน่งที่มีเหตุพิเศษของขรก.พลเรือน (ผู้ปฏิบัติงานด้านนิติกร)',4,4,4,1,'2025-12-12 14:52:00','2025-12-12 14:52:00',0,NULL),(12,'1.1.2.5','เงิน พ.พ.ด.','Procurement Allowance','เงินเพิ่มพิเศษสำหรับผู้ปฏิบัติงานด้านพัสดุ',4,4,5,1,'2025-12-12 14:52:00','2025-12-12 14:52:00',0,NULL),(13,'1.1.2.6','เงิน พ.ส.ร.','Combat Allowance','เงินเพิ่มพิเศษสำหรับการสู้รบ',4,4,6,1,'2025-12-12 14:52:00','2025-12-12 14:52:00',0,NULL),(14,'1.1.2.7','เงิน สปพ.','Welfare Allowance','เงินสวัสดิการสำหรับการปฏิบัติงานประจำสำนักงานในพื้นที่พิเศษ',4,4,7,1,'2025-12-12 14:52:00','2025-12-12 14:52:00',0,NULL),(15,'2.1.1.2','ค่าตอบแทนพิเศษเงินเดือนเต็มขั้น','Special Full Salary Compensation','ค่าตอบแทนพิเศษเงินเดือนเต็มขั้น',1,3,10,1,'2025-12-12 14:52:00','2025-12-12 14:52:00',0,NULL),(16,'2.1.1.3','ค่าตอบแทนพิเศษรายเดือนให้แก่เจ้าหน้าที่ผู้ปฏิบัติงานในพื้นที่จังหวัดชายแดนภาคใต้','Southern Border Province Compensation','ค่าตอบแทนพิเศษสำหรับจังหวัดชายแดนภาคใต้',1,3,11,1,'2025-12-12 14:52:00','2025-12-12 14:52:00',0,NULL),(17,'2.1.2','ค่าใช้จ่าย','Expenses','ค่าใช้จ่ายต่างๆ',1,2,20,1,'2025-12-12 14:52:00','2025-12-12 14:52:00',0,NULL),(18,'2.1.2.1','เงินสมทบกองทุนประกันสังคม','Social Security Fund Contributions','เงินสมทบกองทุนประกันสังคม',15,3,1,1,'2025-12-12 14:52:00','2025-12-12 14:52:00',0,NULL),(19,'2.1.2.2','เงินสมทบกองทุนเงินทดแทน','Compensation Fund Contributions','เงินสมทบกองทุนเงินทดแทน',15,3,2,1,'2025-12-12 14:52:00','2025-12-12 14:52:00',0,NULL),(20,'OPERATIONS','งบดำเนินงาน',NULL,'ค่าตอบแทน ค่าใช้สอย และวัสดุอุปกรณ์',21,1,2,1,'2025-12-14 16:56:41','2025-12-15 17:11:49',0,NULL),(21,'GOVT_PERSONNEL_EXP','รายการค่าใช้จ่ายบุคลากรภาครัฐ','Government Personnel Expenditure','หมวดหมู่หลักสำหรับค่าใช้จ่ายบุคลากรภาครัฐทั้งหมด',NULL,0,0,1,'2025-12-15 17:11:49','2025-12-15 17:11:49',0,NULL);
/*!40000 ALTER TABLE `budget_categories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `budget_category_items`
--

DROP TABLE IF EXISTS `budget_category_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `budget_category_items` (
  `id` int NOT NULL AUTO_INCREMENT,
  `category_id` int DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `code` varchar(500) DEFAULT NULL,
  `parent_id` int DEFAULT NULL,
  `level` tinyint NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'วันเวลาที่สร้าง',
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'วันเวลาที่แก้ไขล่าสุด',
  `sort_order` int NOT NULL DEFAULT '0' COMMENT 'ลำดับการแสดงผล',
  `is_active` tinyint(1) NOT NULL DEFAULT '1' COMMENT 'สถานะการใช้งาน (1=ใช้งาน, 0=ปิด)',
  `description` text COMMENT 'คำอธิบายเพิ่มเติม',
  `deleted_at` timestamp NULL DEFAULT NULL COMMENT 'วันเวลาที่ลบ (soft delete)',
  `created_by` int DEFAULT NULL COMMENT 'ผู้สร้าง (FK to users)',
  `updated_by` int DEFAULT NULL COMMENT 'ผู้แก้ไขล่าสุด (FK to users)',
  PRIMARY KEY (`id`),
  KEY `idx_parent` (`parent_id`),
  KEY `idx_level` (`level`),
  KEY `idx_sort_order` (`sort_order`),
  KEY `idx_is_active` (`is_active`),
  KEY `idx_deleted_at` (`deleted_at`),
  KEY `idx_created_by` (`created_by`),
  KEY `idx_updated_by` (`updated_by`),
  KEY `category_id` (`category_id`),
  CONSTRAINT `fk_budget_category_items_parent_id` FOREIGN KEY (`parent_id`) REFERENCES `budget_category_items` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=89 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `budget_category_items`
--

LOCK TABLES `budget_category_items` WRITE;
/*!40000 ALTER TABLE `budget_category_items` DISABLE KEYS */;
INSERT INTO `budget_category_items` VALUES (1,21,'เงินเดือนและค่าจ้างประจำ','0_เงินเดือนและค่าจ้างประจำ',NULL,0,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(2,21,'เงินเดือน','.1_เงินเดือน',1,1,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(3,21,'อัตราเดิม','.2_อัตราเดิม',2,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(4,21,'อัตราใหม่','.2_อัตราใหม่',2,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(5,21,'เงินอื่นที่จ่ายควบกับเงินเดือน','.2_เงินอื่นที่จ่ายควบกับเงินเดือน',2,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(6,21,'เงินประจำตำแหน่ง','.3_เงินประจำตำแหน่ง',5,3,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(7,21,'เงินประจำตำแหน่ง (บริหารและอำนวยการ)','.4_เงินประจำตำแหน่ง_(บริหารและอำนวยการ)',6,4,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(8,21,'เงินประจำตำแหน่ง (วิชาการ)','.4_เงินประจำตำแหน่ง_(วิชาการ)',6,4,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(9,21,'เงินประจำตำแหน่งประเภทวิชาชีพเฉพาะ (วช) /เชี่ยวชาญเฉพาะ (ชช.)','.4_เงินประจำตำแหน่งประเภทวิชาชีพเฉพาะ_(วช)_/เชี่ยวชาญเฉพาะ_(ชช.)',6,4,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(10,21,'เงินประจำตำแหน่งประเภทวิชาชีพเฉพาะ ตำแหน่งนักวิชาการคอมพิวเตอร์','.5_เงินประจำตำแหน่งประเภทวิชาชีพเฉพาะ_ตำแหน่งนักวิชาการคอมพิวเตอร์',9,5,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(11,21,'เงินประจำตำแหน่งประเภทวิชาชีพเฉพาะ ตำแหน่งวิศวกร/สถาปนิก','.5_เงินประจำตำแหน่งประเภทวิชาชีพเฉพาะ_ตำแหน่งวิศวกร/สถาปนิก',9,5,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(12,21,'ค่าตอบแทนรายเดือนสำหรับข้าราชการ','.3_ค่าตอบแทนรายเดือนสำหรับข้าราชการ',5,3,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(13,21,'ค่าตอบแทนรายเดือนเท่ากับเงินประจำตำแหน่ง','.4_ค่าตอบแทนรายเดือนเท่ากับเงินประจำตำแหน่ง',12,4,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(14,21,'ค่าตอบแทนรายเดือนเท่ากับเงินประจำตำแหน่ง (บริหารและอำนวยการ)','.5_ค่าตอบแทนรายเดือนเท่ากับเงินประจำตำแหน่ง_(บริหารและอำนวยการ)',13,5,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(15,21,'ค่าตอบแทนรายเดือนเท่ากับเงินประจำตำแหน่ง (วิชาการ)','.5_ค่าตอบแทนรายเดือนเท่ากับเงินประจำตำแหน่ง_(วิชาการ)',13,5,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(16,21,'ค่าตอบแทนรายเดือนเท่ากับเงินประจำตำแหน่งประเภทวิชาชีพเฉพาะ (วช) /เชี่ยวชาญเฉพาะ (ชช.)','.5_ค่าตอบแทนรายเดือนเท่ากับเงินประจำตำแหน่งประเภทวิชาชีพเฉพาะ_(วช)_/เชี่ยวชาญเฉพาะ_(ชช.)',13,5,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(17,21,'เงินค่าตอบแทนรายเดือนสำหรับข้าราชการระดับ 8 และ 8ว','.4_เงินค่าตอบแทนรายเดือนสำหรับข้าราชการระดับ_8_และ_8ว',12,4,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(18,21,'เงินช่วยเหลือการครองชีพข้าราชการระดับต้น','.3_เงินช่วยเหลือการครองชีพข้าราชการระดับต้น',5,3,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(19,21,'เงิน พ.ต.ก.  (เงินเพิ่มตำแหน่งที่มีเหตุพิเศษของข้าราชการพลเรือนสำหรับผู้ปฏิบัติงานด้านนิติกร)','.3_เงิน_พ.ต.ก._(เงินเพิ่มตำแหน่งที่มีเหตุพิเศษของข้าราชการพลเรือนสำหรับผู้ปฏิบัติงานด้านนิติกร)',5,3,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(20,21,'เงิน พ.พ.ด. (เงินเพิ่มพิเศษสำหรับผู้ปฏิบัติงานด้านพัสดุ)','.3_เงิน_พ.พ.ด._(เงินเพิ่มพิเศษสำหรับผู้ปฏิบัติงานด้านพัสดุ)',5,3,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(21,21,'เงิน พ.ส.ร. (เงินเพิ่มพิเศษสำหรับการสู้รบ)','.3_เงิน_พ.ส.ร._(เงินเพิ่มพิเศษสำหรับการสู้รบ)',5,3,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(22,21,'เงิน สปพ. (เงินสวัสดิการสำหรับการปฏิบัติงานประจำสำนักงานในพื้นที่พิเศษ)','.3_เงิน_สปพ._(เงินสวัสดิการสำหรับการปฏิบัติงานประจำสำนักงานในพื้นที่พิเศษ)',5,3,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(23,21,'ค่าจ้างประจำ','.1_ค่าจ้างประจำ',1,1,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(24,21,'อัตราเดิม','.2_อัตราเดิม',23,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(25,21,'อัตราใหม่','.2_อัตราใหม่',23,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(26,21,'เงินอื่นที่จ่ายควบกับค่าจ้างประจำ','.2_เงินอื่นที่จ่ายควบกับค่าจ้างประจำ',23,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(27,21,'ค่าตอบแทนรายเดือนลูกจ้างประจำ','.3_ค่าตอบแทนรายเดือนลูกจ้างประจำ',26,3,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(28,21,'เงินช่วยเหลือค่าครองชีพ','.3_เงินช่วยเหลือค่าครองชีพ',26,3,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(29,21,'เงิน พ.ส.ร. (เงินเพิ่มพิเศษสำหรับการสู้รบ)','.3_เงิน_พ.ส.ร._(เงินเพิ่มพิเศษสำหรับการสู้รบ)',26,3,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(30,21,'ค่าตอบแทนพนักงานราชการ','0_ค่าตอบแทนพนักงานราชการ',NULL,0,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(31,21,'ค่าตอบแทนพนักงานราชการ','.1_ค่าตอบแทนพนักงานราชการ',30,1,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(32,21,'อัตราเดิม','.2_อัตราเดิม',31,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(33,21,'อัตราใหม่','.2_อัตราใหม่',31,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(34,21,'เงินอื่นที่จ่ายควบกับค่าตอบแทนพนักงานราชการ','.2_เงินอื่นที่จ่ายควบกับค่าตอบแทนพนักงานราชการ',31,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(35,21,'เงินช่วยเหลือการครองชีพชั่วคราวพนักงานราชการ','.3_เงินช่วยเหลือการครองชีพชั่วคราวพนักงานราชการ',34,3,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(36,21,'ค่าตอบแทนใช้สอยและวัสดุ','0_ค่าตอบแทนใช้สอยและวัสดุ',NULL,0,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(37,21,'ค่าตอบแทน','.1_ค่าตอบแทน',36,1,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(38,21,'ค่าเช่าบ้าน','.2_ค่าเช่าบ้าน',37,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(39,21,'ค่าตอบแทนพิเศษเงินเดือนเต็มขั้น','.2_ค่าตอบแทนพิเศษเงินเดือนเต็มขั้น',37,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(40,21,'ค่าตอบแทนพิเศษค่าจ้างเต็มขั้น','.2_ค่าตอบแทนพิเศษค่าจ้างเต็มขั้น',37,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(41,21,'ค่าตอบแทนพิเศษรายเดือนให้แก่เจ้าหน้าที่ผู้ปฎิบัติงานในพื้นที่จังหวัดชายแดนภาคใต้','.2_ค่าตอบแทนพิเศษรายเดือนให้แก่เจ้าหน้าที่ผู้ปฎิบัติงานในพื้นที่จังหวัดชายแดนภาคใต้',37,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(42,21,'ค่าใช้สอย','.1_ค่าใช้สอย',36,1,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(43,21,'เงินสมทบกองทุนประกันสังคม','.2_เงินสมทบกองทุนประกันสังคม',42,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(44,21,'ค่าตอบแทนผู้ปฏิบัติงานให้ทางราชการ','.2_ค่าตอบแทนผู้ปฏิบัติงานให้ทางราชการ',37,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(45,21,'ค่าตอบแทนการปฏิบัติงานนอกเวลาราชการ','.2_ค่าตอบแทนการปฏิบัติงานนอกเวลาราชการ',37,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(46,21,'ค่าเบี้ยประชุมกรรมการ','.2_ค่าเบี้ยประชุมกรรมการ',37,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(47,21,'ค่าตอบแทนเหมาจ่ายแทนการจัดหารถประจำตำแหน่ง','.2_ค่าตอบแทนเหมาจ่ายแทนการจัดหารถประจำตำแหน่ง',37,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(48,21,'ค่าตอบแทนการปฏิบัติงานของคณะกรรมการตรวจสอบและประเมินผลประจำกระทรวงยุติธรรม','.2_ค่าตอบแทนการปฏิบัติงานของคณะกรรมการตรวจสอบและประเมินผลประจำกระทรวงยุติธรรม',37,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(49,21,'ค่าเบี้ยเลี้ยง ค่าเช่าที่พักและค่าพาหนะ','.2_ค่าเบี้ยเลี้ยง_ค่าเช่าที่พักและค่าพาหนะ',42,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(50,21,'ค่าซ่อมแซมยานพาหนะและขนส่ง','.2_ค่าซ่อมแซมยานพาหนะและขนส่ง',42,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(51,21,'ค่าซ่อมแซมครุภัณฑ์','.2_ค่าซ่อมแซมครุภัณฑ์',42,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(52,21,'ค่าเช่าเครื่องถ่ายเอกสารระบบดิจิทัล','.2_ค่าเช่าเครื่องถ่ายเอกสารระบบดิจิทัล',42,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(53,21,'ค่าเช่ารถยนต์ประจำตำแหน่งปลัดกระทรวงยุติธรรม พร้อมพนักงานขับรถยนต์','.2_ค่าเช่ารถยนต์ประจำตำแหน่งปลัดกระทรวงยุติธรรม_พร้อมพนักงานขับรถยนต์',42,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(54,21,'ค่าเช่ารถยนต์ประจำตำแหน่งรัฐมนตรีว่าการกระทรวงยุติธรรม พร้อมพนักงานขับรถยนต์','.2_ค่าเช่ารถยนต์ประจำตำแหน่งรัฐมนตรีว่าการกระทรวงยุติธรรม_พร้อมพนักงานขับรถยนต์',42,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(55,21,'ค่าจ้างเหมาบุคลากรช่วยปฏิบัติงาน','.2_ค่าจ้างเหมาบุคลากรช่วยปฏิบัติงาน',42,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(56,21,'ค่ารับรองและพิธีการ','.2_ค่ารับรองและพิธีการ',42,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(57,21,'ค่าธรรมเนียม','.2_ค่าธรรมเนียม',42,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(58,21,'ค่าใช้จ่ายเพื่อการขับเคลื่อนนโยบายกระทรวงยุติธรรม','.2_ค่าใช้จ่ายเพื่อการขับเคลื่อนนโยบายกระทรวงยุติธรรม',42,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(59,21,'ค่าธรรมเนียมเก็บขนขยะมูลฝอย','.2_ค่าธรรมเนียมเก็บขนขยะมูลฝอย',42,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(60,21,'โครงการติดตามนโยบายและตรวจราชการหน่วยงานในสังกัดกระทรวงยุติธรรม ของผู้บริหารกระทรวงยุติธรรม','.2_โครงการติดตามนโยบายและตรวจราชการหน่วยงานในสังกัดกระทรวงยุติธรรม_ของผู้บริหารกระทรวงยุติธรรม',42,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(61,21,'ค่าใช้จ่ายในการพิธีรับพระราชทานเครื่องราชอิสริยากรณ์ ชั้นสายสะพาย เบื้องหน้าพระบรมฉายาลักษณ์พระบาทสมเด็จพระเจ้าอยู่หัว','.2_ค่าใช้จ่ายในการพิธีรับพระราชทานเครื่องราชอิสริยากรณ์_ชั้นสายสะพาย_เบื้องหน้าพระบรมฉายาลักษณ์พระบาทสมเด็จพระเจ้าอยู่หัว',42,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(62,21,'โครงการจัดงานวันสถาปนากระทรวงยุติธรรม ครบรอบ 135 ปี','.2_โครงการจัดงานวันสถาปนากระทรวงยุติธรรม_ครบรอบ_135_ปี',42,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(63,21,'ค่าจ้างเหมาพนักงานขับรถยนต์ (เพิ่มเติม)','.2_ค่าจ้างเหมาพนักงานขับรถยนต์_(เพิ่มเติม)',42,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(64,21,'โครงการบริหารงานการรักษาความปลอดภัยในอาคารและพื้นที่ี่กระทรวงยุติธรรม','.2_โครงการบริหารงานการรักษาความปลอดภัยในอาคารและพื้นที่ี่กระทรวงยุติธรรม',42,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(65,21,'การจ้างเหมาบริการเพื่อจัดทำข้อมูลสนับสนุนเพื่อประกอบการกำหนดนโยบายของผู้บริหาร','.2_การจ้างเหมาบริการเพื่อจัดทำข้อมูลสนับสนุนเพื่อประกอบการกำหนดนโยบายของผู้บริหาร',42,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(66,21,'ค่าธรรมเนียมฝากมาตรวัดน้ำ','.2_ค่าธรรมเนียมฝากมาตรวัดน้ำ',42,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(67,21,'ค่าจ้างเหมาบริการ','.2_ค่าจ้างเหมาบริการ',42,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(68,21,'ค่าบำรุงรักษาระบบเทคโนโลยีสารสนเทศ','.2_ค่าบำรุงรักษาระบบเทคโนโลยีสารสนเทศ',42,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(69,21,'ค่าใช้จ่ายในการจัดหาหรือการต่อลิขสิทธิ์','.2_ค่าใช้จ่ายในการจัดหาหรือการต่อลิขสิทธิ์',42,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(70,21,'ค่าใช้จ่ายในการบริหารจัดการเชิงกลยุทธ์','.2_ค่าใช้จ่ายในการบริหารจัดการเชิงกลยุทธ์',42,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(71,21,'ค่าใช้จ่ายในการพัฒนาระบบบริหาร','.2_ค่าใช้จ่ายในการพัฒนาระบบบริหาร',42,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(72,21,'ค่าใช้จ่ายในการสัมมนาและฝึกอบรม','.2_ค่าใช้จ่ายในการสัมมนาและฝึกอบรม',42,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(73,21,'วัสดุ','.1_วัสดุ',36,1,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(74,21,'ค่าสาธารณูปโภค','0_ค่าสาธารณูปโภค',NULL,0,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(75,21,'ค่าครุภัณฑ์ ที่ดินและสิ่งก่อสร้าง','0_ค่าครุภัณฑ์_ที่ดินและสิ่งก่อสร้าง',NULL,0,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(76,21,'ค่าครุภัณฑ์','.1_ค่าครุภัณฑ์',75,1,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(77,21,'ครุภัณฑ์คอมพิวเตอร์','.2_ครุภัณฑ์คอมพิวเตอร์',76,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(78,21,'ที่ดินและสิ่งก่อสร้าง','.1_ที่ดินและสิ่งก่อสร้าง',75,1,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(79,21,'ครุภัณฑ์สำนักงาน','.2_ครุภัณฑ์สำนักงาน',76,2,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(80,21,'ค่าที่ดินและสิ่งก่อสร้าง','.1_ค่าที่ดินและสิ่งก่อสร้าง',75,1,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(81,21,'ค่าใช้จ่ายในการพัฒนากฎหมาย','0_ค่าใช้จ่ายในการพัฒนากฎหมาย',NULL,0,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(82,21,'ค่าใช้จ่ายในการขับเคลื่อนงานยุติธรรมชุมชน','0_ค่าใช้จ่ายในการขับเคลื่อนงานยุติธรรมชุมชน',NULL,0,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(83,21,'ค่าใช้จ่ายสำหรับโครงการกำลังงใจ','0_ค่าใช้จ่ายสำหรับโครงการกำลังงใจ',NULL,0,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(84,21,'ค่าใช้จ่ายโครงการส่งเสริมความปลอดภัยด้านการท่องเที่ยว','0_ค่าใช้จ่ายโครงการส่งเสริมความปลอดภัยด้านการท่องเที่ยว',NULL,0,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(85,21,'ค่าใช้จ่ายโครงการพัฒนาทักษะดิจิทัลสำหรับบุคลากรภาครัฐเพื่อการขับเคลื่อนรัฐบาลดิจิทัล','0_ค่าใช้จ่ายโครงการพัฒนาทักษะดิจิทัลสำหรับบุคลากรภาครัฐเพื่อการขับเคลื่อนรัฐบาลดิจิทัล',NULL,0,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(86,21,'ค่าใช้จ่ายในการพัฒนาระบบบริหารเพื่อต่อต้านการทุจริตและส่งเสริมคุ้มครองจริยธรรม','0_ค่าใช้จ่ายในการพัฒนาระบบบริหารเพื่อต่อต้านการทุจริตและส่งเสริมคุ้มครองจริยธรรม',NULL,0,'2025-12-29 11:53:46','2026-01-10 04:59:34',0,1,NULL,NULL,NULL,NULL),(87,21,'ค่าตอบแทนรายเดือนเท่ากับเงินประจำตำแหน่งประเภทวิชาชีพเฉพาะ ตำแหน่งนักวิชาการคอมพิวเตอร์',NULL,16,6,'2026-01-05 12:45:08','2026-01-10 04:59:34',1,1,NULL,NULL,NULL,NULL),(88,21,'ค่าตอบแทนรายเดือนเท่ากับเงินประจำตำแหน่งประเภทวิชาชีพเฉพาะ ตำแหน่งวิศวกร/สถาปนิก',NULL,16,6,'2026-01-05 12:45:09','2026-01-10 04:59:34',2,1,NULL,NULL,NULL,NULL);
/*!40000 ALTER TABLE `budget_category_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `budget_line_items`
--

DROP TABLE IF EXISTS `budget_line_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `budget_line_items` (
  `id` int NOT NULL AUTO_INCREMENT,
  `fiscal_year` int NOT NULL DEFAULT '2569',
  `budget_type_id` int DEFAULT NULL COMMENT 'FK: budget_types',
  `plan_id` int DEFAULT NULL COMMENT 'FK: plans',
  `project_id` int DEFAULT NULL COMMENT 'FK: projects',
  `activity_id` int DEFAULT NULL COMMENT 'FK: activities',
  `expense_type_id` int DEFAULT NULL COMMENT 'FK: expense_types',
  `expense_group_id` int DEFAULT NULL COMMENT 'FK: expense_groups',
  `expense_item_id` int DEFAULT NULL COMMENT 'FK: expense_items (lowest level)',
  `source` enum('manual','computed') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'manual' COMMENT 'manual=พิมพ์มือ · computed=คำนวณจากอัตรากำลัง (positions)',
  `ministry_id` int DEFAULT NULL COMMENT 'กระทรวง: organizations.id',
  `department_id` int DEFAULT NULL COMMENT 'กรม: organizations.id',
  `division_id` int DEFAULT NULL COMMENT 'กอง: organizations.id',
  `section_id` int DEFAULT NULL COMMENT 'กลุ่มงาน: organizations.id',
  `province_id` int DEFAULT NULL COMMENT 'FK: provinces',
  `province_group_id` int DEFAULT NULL COMMENT 'FK: province_groups',
  `province_zone_id` int DEFAULT NULL COMMENT 'FK: province_zones',
  `inspection_zone_id` int DEFAULT NULL COMMENT 'FK: inspection_zones',
  `allocated_pba` decimal(15,2) DEFAULT '0.00' COMMENT 'งบ พรบ.',
  `allocated_received` decimal(15,2) DEFAULT '0.00' COMMENT 'งบจัดสรร',
  `transfer_in` decimal(15,2) DEFAULT '0.00' COMMENT 'โอนเข้า',
  `transfer_out` decimal(15,2) DEFAULT '0.00' COMMENT 'โอนออก',
  `disbursed` decimal(15,2) DEFAULT '0.00' COMMENT 'เบิกจ่าย',
  `po_commitment` decimal(15,2) DEFAULT '0.00' COMMENT 'PO',
  `remaining` decimal(15,2) DEFAULT '0.00' COMMENT 'คงเหลือ',
  `region_type` enum('central','regional') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'central' COMMENT 'ส่วนกลาง/ภูมิภาค',
  `remarks` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT 'หมายเหตุ',
  `status` enum('active','closed','frozen') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'active',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `created_by` int DEFAULT NULL,
  `updated_by` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_fiscal_year` (`fiscal_year`),
  KEY `idx_plan` (`plan_id`),
  KEY `idx_project` (`project_id`),
  KEY `idx_activity` (`activity_id`),
  KEY `idx_division` (`division_id`),
  KEY `idx_status` (`status`),
  KEY `fk_budget_line_items_budget_type_id` (`budget_type_id`),
  KEY `fk_budget_line_items_expense_type_id` (`expense_type_id`),
  KEY `fk_budget_line_items_expense_group_id` (`expense_group_id`),
  KEY `fk_budget_line_items_expense_item_id` (`expense_item_id`),
  KEY `fk_budget_line_items_province_id` (`province_id`),
  CONSTRAINT `fk_budget_line_items_activity_id` FOREIGN KEY (`activity_id`) REFERENCES `activities` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_budget_line_items_budget_type_id` FOREIGN KEY (`budget_type_id`) REFERENCES `budget_types` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_budget_line_items_expense_group_id` FOREIGN KEY (`expense_group_id`) REFERENCES `expense_groups` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_budget_line_items_expense_item_id` FOREIGN KEY (`expense_item_id`) REFERENCES `expense_items` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_budget_line_items_expense_type_id` FOREIGN KEY (`expense_type_id`) REFERENCES `expense_types` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_budget_line_items_plan_id` FOREIGN KEY (`plan_id`) REFERENCES `plans` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_budget_line_items_project_id` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_budget_line_items_province_id` FOREIGN KEY (`province_id`) REFERENCES `provinces` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=332 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='รายการงบประมาณ (จาก CSV - รวม all dimensions)';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `budget_line_items`
--

LOCK TABLES `budget_line_items` WRITE;
/*!40000 ALTER TABLE `budget_line_items` DISABLE KEYS */;
INSERT INTO `budget_line_items` VALUES (219,2569,1,15,21,31,1,1,2,'manual',1,2,3,4,1,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:26','2026-01-01 07:47:26',NULL,NULL,NULL),(220,2569,1,15,21,31,1,1,3,'manual',1,2,3,4,1,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:26','2026-01-01 07:47:26',NULL,NULL,NULL),(221,2569,1,15,21,31,1,1,6,'manual',1,2,3,4,1,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:26','2026-01-01 07:47:26',NULL,NULL,NULL),(222,2569,1,15,21,31,1,1,7,'manual',1,2,3,4,1,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:26','2026-01-01 07:47:26',NULL,NULL,NULL),(225,2569,1,15,21,31,1,1,13,'manual',1,2,3,4,1,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:26','2026-01-01 07:47:26',NULL,NULL,NULL),(226,2569,1,15,21,31,1,1,14,'manual',1,2,3,4,1,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:26','2026-01-01 07:47:26',NULL,NULL,NULL),(229,2569,1,15,21,31,1,1,16,'manual',1,2,3,4,1,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,NULL),(230,2569,1,15,21,31,1,1,17,'manual',1,2,3,4,1,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,NULL),(231,2569,1,15,21,31,1,1,18,'manual',1,2,3,4,1,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,NULL),(232,2569,1,15,21,31,1,1,19,'manual',1,2,3,4,1,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,NULL),(233,2569,1,15,21,31,1,1,20,'manual',1,2,3,4,1,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,NULL),(234,2569,1,15,21,31,1,1,21,'manual',1,2,3,4,1,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,NULL),(235,2569,1,15,21,31,1,1,23,'manual',1,2,3,4,1,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,NULL),(236,2569,1,15,21,31,1,1,24,'manual',1,2,3,4,1,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,NULL),(237,2569,1,15,21,31,1,1,26,'manual',1,2,3,4,1,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,NULL),(238,2569,1,15,21,31,1,1,27,'manual',1,2,3,4,1,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,NULL),(239,2569,1,15,21,31,1,1,28,'manual',1,2,3,4,1,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,NULL),(240,2569,1,15,21,31,1,2,30,'manual',1,2,3,4,1,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,NULL),(241,2569,1,15,21,31,1,2,31,'manual',1,2,3,4,1,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,NULL),(242,2569,1,15,21,31,1,2,33,'manual',1,2,3,4,1,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,NULL),(243,2569,1,15,21,31,2,3,35,'manual',1,2,3,4,1,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,NULL),(244,2569,1,15,21,31,2,3,36,'manual',1,2,3,4,1,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,NULL),(245,2569,1,15,21,31,2,3,37,'manual',1,2,3,4,1,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,NULL),(246,2569,1,15,21,31,2,3,38,'manual',1,2,3,4,1,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,NULL),(247,2569,1,15,21,31,2,3,40,'manual',1,2,3,4,1,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,NULL),(248,2569,1,15,21,31,2,3,40,'manual',1,2,3,4,1,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,NULL),(249,2569,2,16,22,32,2,3,41,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(250,2569,2,16,22,32,2,3,42,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(251,2569,2,16,22,32,2,3,43,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(252,2569,2,16,22,32,2,3,44,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(253,2569,2,16,22,32,2,3,45,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(254,2569,2,16,22,32,2,3,46,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(255,2569,2,16,22,32,2,3,47,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(256,2569,2,16,22,32,2,3,48,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(257,2569,2,16,22,32,2,3,49,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(258,2569,2,16,22,32,2,3,50,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(259,2569,2,16,22,32,2,3,51,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(260,2569,2,16,22,32,2,3,52,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(261,2569,2,16,22,32,2,3,53,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(262,2569,2,16,22,32,2,3,54,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(263,2569,2,16,22,32,2,3,55,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(264,2569,2,16,22,32,2,3,56,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(265,2569,2,16,22,32,2,3,57,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(266,2569,2,16,22,32,2,3,58,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(267,2569,2,16,22,32,2,3,59,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(268,2569,2,16,22,32,2,3,60,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(269,2569,2,16,22,32,2,3,61,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(270,2569,2,16,22,32,2,3,62,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(271,2569,2,16,22,32,2,3,63,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(272,2569,2,16,22,32,2,3,64,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(273,2569,2,16,22,32,2,3,64,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(274,2569,2,16,22,32,2,3,64,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(275,2569,2,16,22,32,2,3,65,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(276,2569,2,16,22,32,2,3,65,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(277,2569,2,16,22,32,2,3,65,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(278,2569,2,16,22,32,2,3,66,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(279,2569,2,16,22,32,2,3,66,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(280,2569,2,16,22,32,2,3,67,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(281,2569,2,16,22,32,2,3,67,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(282,2569,2,16,22,32,2,3,67,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(283,2569,2,16,22,32,2,3,68,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(284,2569,2,16,22,32,2,3,68,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(285,2569,2,16,22,32,2,3,68,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(286,2569,2,16,22,32,2,3,69,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(287,2569,2,16,22,32,2,3,69,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(288,2569,2,16,22,32,2,3,69,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(289,2569,2,16,22,32,2,3,70,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(290,2569,2,16,22,32,2,3,70,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(291,2569,2,16,22,32,2,3,70,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(292,2569,2,16,22,32,2,4,NULL,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(293,2569,2,16,22,32,2,4,NULL,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(294,2569,2,16,22,32,2,4,NULL,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(295,2569,2,16,22,32,3,5,72,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(296,2569,2,16,22,32,3,5,72,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(297,2569,2,16,22,32,3,5,72,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(298,2569,2,16,22,32,3,5,73,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(299,2569,2,16,22,32,3,5,73,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(300,2569,2,16,22,32,3,5,73,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(301,2569,2,16,22,32,4,6,NULL,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(302,2569,2,16,22,32,4,6,NULL,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(303,2569,2,16,22,32,4,6,NULL,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(304,2569,2,16,22,33,5,7,NULL,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(305,2569,2,16,22,33,4,6,NULL,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(306,2569,2,16,22,34,4,6,NULL,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(307,2569,2,16,22,35,4,6,NULL,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(308,2569,2,17,23,36,5,7,NULL,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(309,2569,2,17,23,36,4,6,NULL,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(310,2569,2,18,24,37,4,6,NULL,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(311,2569,2,18,24,38,2,3,34,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(312,2569,2,18,24,38,2,3,39,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(313,2569,2,18,24,38,2,3,70,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(314,2569,2,18,24,38,2,4,NULL,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(315,2569,2,18,24,38,3,5,74,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(316,2569,2,18,24,38,3,5,72,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(317,2569,2,18,24,38,3,5,75,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(318,2569,2,18,24,38,3,5,75,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(319,2569,2,18,24,38,5,7,NULL,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(320,2569,2,18,24,38,4,6,NULL,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(321,2569,2,18,25,39,4,8,NULL,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(322,2569,2,18,26,40,4,9,NULL,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(323,2569,2,18,26,41,4,10,NULL,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(324,2569,2,19,27,42,4,11,NULL,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(325,2569,3,20,28,43,4,12,NULL,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(326,2569,3,20,29,44,2,3,NULL,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(327,2569,3,21,30,45,4,13,NULL,'manual',1,2,NULL,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:27','2026-01-03 21:55:48',NULL,NULL,NULL),(328,2569,NULL,15,21,31,2,3,77,'manual',NULL,NULL,3,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central',NULL,'active','2026-01-04 14:12:10','2026-01-04 14:12:10',NULL,NULL,NULL),(329,2569,1,15,21,31,1,1,15,'manual',1,2,3,4,1,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central',NULL,'active','2026-01-05 15:52:29','2026-01-05 15:52:29',NULL,NULL,NULL),(330,2569,1,15,21,31,1,1,9,'manual',1,2,3,4,1,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central',NULL,'active','2026-01-05 15:52:29','2026-01-05 15:52:29',NULL,NULL,NULL),(331,2569,1,15,21,31,1,1,10,'manual',1,2,3,4,1,NULL,NULL,NULL,0.00,0.00,0.00,0.00,0.00,0.00,0.00,'central',NULL,'active','2026-01-05 15:52:29','2026-01-05 15:52:29',NULL,NULL,NULL),(332,2570,1,15,21,31,1,1,2,'manual',1,2,3,4,1,NULL,NULL,NULL,12345.67,0.00,0.00,0.00,0.00,0.00,0.00,'central','','active','2026-01-01 07:47:26','2026-01-01 07:47:26',NULL,NULL,NULL);
/*!40000 ALTER TABLE `budget_line_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `budget_monthly_snapshots`
--

DROP TABLE IF EXISTS `budget_monthly_snapshots`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `budget_monthly_snapshots` (
  `id` int NOT NULL AUTO_INCREMENT,
  `allocation_id` int DEFAULT NULL,
  `organization_id` int DEFAULT NULL COMMENT 'org-level snapshot',
  `fiscal_year` int NOT NULL,
  `allocated_pba` decimal(15,2) DEFAULT NULL COMMENT 'งบตาม พรบ.',
  `snapshot_date` date NOT NULL COMMENT 'วันที่บันทึก (สิ้นเดือน)',
  `allocated_received` decimal(15,2) DEFAULT '0.00',
  `transfer` decimal(15,2) DEFAULT NULL COMMENT 'โอนจัดสรร/โอนเปลี่ยนแปลง',
  `disbursed` decimal(15,2) DEFAULT '0.00',
  `pending` decimal(15,2) DEFAULT NULL COMMENT 'ขออนุมัติวงเงิน',
  `po_commitment` decimal(15,2) DEFAULT '0.00',
  `remaining` decimal(15,2) DEFAULT '0.00',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `source` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'เช่น pdf_import',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_bms_org_date` (`organization_id`,`fiscal_year`,`snapshot_date`),
  KEY `idx_snapshot_date` (`snapshot_date`),
  KEY `idx_allocation_fiscal` (`allocation_id`,`fiscal_year`),
  KEY `idx_bms_org` (`organization_id`,`fiscal_year`,`snapshot_date`),
  CONSTRAINT `fk_bms_org` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=661 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `budget_monthly_snapshots`
--

LOCK TABLES `budget_monthly_snapshots` WRITE;
/*!40000 ALTER TABLE `budget_monthly_snapshots` DISABLE KEYS */;
INSERT INTO `budget_monthly_snapshots` VALUES (1,NULL,7,2568,1000000.00,'2024-10-28',500000.00,0.00,500000.00,1000.00,0.00,0.00,'2026-06-17 17:22:56','pdf_import'),(2,NULL,7,2568,1000000.00,'2024-11-29',500000.00,0.00,500000.00,2500.00,0.00,0.00,'2026-06-17 17:22:56','pdf_import'),(3,NULL,7,2568,1000000.00,'2024-12-23',500000.00,0.00,500000.00,5000.00,0.00,0.00,'2026-06-17 17:22:56','pdf_import');
/*!40000 ALTER TABLE `budget_monthly_snapshots` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `budget_records`
--

DROP TABLE IF EXISTS `budget_records`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `budget_records` (
  `id` int NOT NULL AUTO_INCREMENT,
  `budget_id` int NOT NULL,
  `record_date` date NOT NULL COMMENT 'วันที่บันทึก',
  `record_period` enum('beginning','mid','end') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'beginning' COMMENT 'ช่วงเวลา: ต้นเดือน/กลางเดือน/ปลายเดือน',
  `transfer_allocation` decimal(15,2) DEFAULT NULL,
  `spent_amount` decimal(15,2) DEFAULT NULL,
  `request_amount` decimal(15,2) DEFAULT NULL,
  `po_amount` decimal(15,2) DEFAULT NULL,
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT 'หมายเหตุ',
  `created_by` int DEFAULT NULL,
  `updated_by` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `created_by` (`created_by`),
  KEY `updated_by` (`updated_by`),
  KEY `idx_budget_date` (`budget_id`,`record_date`),
  KEY `idx_record_date` (`record_date`),
  CONSTRAINT `budget_records_ibfk_1` FOREIGN KEY (`budget_id`) REFERENCES `budgets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `budget_records_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `budget_records_ibfk_3` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='บันทึกข้อมูลงบประมาณรายเดือน (ต้น/กลาง/ปลายเดือน)';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `budget_records`
--

LOCK TABLES `budget_records` WRITE;
/*!40000 ALTER TABLE `budget_records` DISABLE KEYS */;
/*!40000 ALTER TABLE `budget_records` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `budget_request_approvals`
--

DROP TABLE IF EXISTS `budget_request_approvals`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `budget_request_approvals` (
  `id` int NOT NULL AUTO_INCREMENT,
  `budget_request_id` int NOT NULL,
  `action` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `level` int DEFAULT NULL COMMENT 'ขั้นที่ดำเนินการ',
  `user_id` int NOT NULL,
  `note` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_request_id` (`budget_request_id`),
  CONSTRAINT `budget_request_approvals_ibfk_1` FOREIGN KEY (`budget_request_id`) REFERENCES `budget_requests` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `budget_request_approvals`
--

LOCK TABLES `budget_request_approvals` WRITE;
/*!40000 ALTER TABLE `budget_request_approvals` DISABLE KEYS */;
INSERT INTO `budget_request_approvals` VALUES (1,504,'created',NULL,2,NULL,'2026-08-22 15:31:55'),(2,504,'submitted',NULL,2,NULL,'2026-08-22 15:31:55'),(3,504,'approved',NULL,2,NULL,'2026-08-22 15:31:58'),(4,505,'created',NULL,2,NULL,'2026-08-22 15:32:08'),(5,505,'submitted',NULL,2,NULL,'2026-08-22 15:32:10'),(6,505,'rejected',NULL,2,'งบประมาณไม่เพียงพอ','2026-08-22 15:32:12'),(7,506,'created',NULL,2,NULL,'2026-08-23 04:11:36'),(9,507,'created',NULL,2,NULL,'2026-08-23 04:12:40'),(10,508,'created',NULL,2,NULL,'2026-08-23 04:14:36'),(13,511,'created',NULL,2,NULL,'2026-08-23 11:15:16');
/*!40000 ALTER TABLE `budget_request_approvals` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `budget_request_items`
--

DROP TABLE IF EXISTS `budget_request_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `budget_request_items` (
  `id` int NOT NULL AUTO_INCREMENT,
  `budget_request_id` int NOT NULL,
  `category_item_id` int DEFAULT NULL,
  `item_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `quantity` decimal(12,2) DEFAULT '0.00',
  `unit_price` decimal(15,2) DEFAULT '0.00',
  `amount` decimal(15,2) DEFAULT '0.00',
  `remark` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_request_id` (`budget_request_id`),
  KEY `idx_category_item` (`category_item_id`),
  CONSTRAINT `budget_request_items_ibfk_1` FOREIGN KEY (`budget_request_id`) REFERENCES `budget_requests` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=104 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `budget_request_items`
--

LOCK TABLES `budget_request_items` WRITE;
/*!40000 ALTER TABLE `budget_request_items` DISABLE KEYS */;
INSERT INTO `budget_request_items` VALUES (1,289,9,'ค่าตอบแทนรายเดือนเท่ากับเงินประจำตำแหน่งประเภทวิชาชีพเฉพาะ ตำแหน่งนักวิชาการคอมพิวเตอร์',0.00,0.00,0.00,'','2026-01-11 13:55:02','2026-01-11 13:55:02'),(2,289,10,'ค่าตอบแทนรายเดือนเท่ากับเงินประจำตำแหน่งประเภทวิชาชีพเฉพาะ ตำแหน่งวิศวกร/สถาปนิก',0.00,0.00,0.00,'','2026-01-11 13:55:02','2026-01-11 13:55:02'),(3,289,13,'ค่าตอบแทนรายเดือนเท่ากับเงินประจำตำแหน่ง (บริหารและอำนวยการ)',0.00,0.00,0.00,'','2026-01-11 13:55:02','2026-01-11 13:55:02'),(4,289,14,'ค่าตอบแทนรายเดือนเท่ากับเงินประจำตำแหน่ง (วิชาการ)',0.00,0.00,0.00,'','2026-01-11 13:55:02','2026-01-11 13:55:02'),(5,289,16,'เงินค่าตอบแทนรายเดือนสำหรับข้าราชการระดับ 8 และ 8ว',0.00,0.00,0.00,'','2026-01-11 13:55:02','2026-01-11 13:55:02'),(6,289,6,'เงินประจำตำแหน่ง (บริหารและอำนวยการ)',5.00,200.00,1000.00,'','2026-01-11 13:55:02','2026-01-13 12:55:54'),(7,289,7,'เงินประจำตำแหน่ง (วิชาการ)',0.00,0.00,0.00,'','2026-01-11 13:55:02','2026-01-11 13:55:02'),(8,289,20,'เงิน พ.ส.ร. (เงินเพิ่มพิเศษสำหรับการสู้รบ)',0.00,0.00,0.00,'','2026-01-11 13:55:02','2026-01-11 13:55:02'),(9,289,21,'เงิน สปพ. (เงินสวัสดิการสำหรับการปฏิบัติงานประจำสำนักงานในพื้นที่พิเศษ)',0.00,0.00,0.00,'','2026-01-11 13:55:02','2026-01-12 13:43:50'),(10,289,17,'เงินช่วยเหลือการครองชีพข้าราชการระดับต้น',0.00,0.00,0.00,'','2026-01-11 13:55:02','2026-01-11 13:55:02'),(11,289,18,'เงิน พ.ต.ก.  (เงินเพิ่มตำแหน่งที่มีเหตุพิเศษของข้าราชการพลเรือนสำหรับผู้ปฏิบัติงานด้านนิติกร)',0.00,0.00,0.00,'','2026-01-11 13:55:02','2026-01-11 13:55:02'),(12,289,19,'เงิน พ.พ.ด. (เงินเพิ่มพิเศษสำหรับผู้ปฏิบัติงานด้านพัสดุ)',0.00,0.00,0.00,'','2026-01-11 13:55:02','2026-01-11 13:55:02'),(13,289,2,'อัตราเดิม',10.00,0.00,1000000.00,'','2026-01-11 13:55:02','2026-01-12 13:31:12'),(14,289,3,'อัตราใหม่',0.00,0.00,0.00,'','2026-01-11 13:55:02','2026-01-11 13:55:02'),(15,289,23,'อัตราเดิม',0.00,0.00,0.00,'','2026-01-11 13:55:02','2026-01-11 13:55:02'),(16,289,26,'ค่าตอบแทนรายเดือนลูกจ้างประจำ',0.00,0.00,0.00,'','2026-01-11 13:55:02','2026-01-11 13:55:02'),(17,289,27,'เงินช่วยเหลือค่าครองชีพ',0.00,0.00,0.00,'','2026-01-11 13:55:02','2026-01-11 13:55:02'),(18,289,28,'เงิน พ.ส.ร. (เงินเพิ่มพิเศษสำหรับการสู้รบ)',0.00,0.00,0.00,'','2026-01-11 13:55:02','2026-01-11 13:55:02'),(19,289,24,'อัตราใหม่',0.00,0.00,0.00,'','2026-01-11 13:55:02','2026-01-11 13:55:02'),(20,289,30,'อัตราเดิม',213.00,0.00,5000000.00,'','2026-01-11 13:55:02','2026-01-12 18:25:04'),(21,289,31,'อัตราใหม่',0.00,0.00,0.00,'','2026-01-11 13:55:02','2026-01-11 13:55:02'),(22,289,33,'เงินช่วยเหลือการครองชีพชั่วคราวพนักงานราชการ',0.00,0.00,0.00,'','2026-01-11 13:55:03','2026-01-11 13:55:03'),(23,289,36,'ค่าตอบแทนพิเศษเงินเดือนเต็มขั้น',2.00,0.00,20.00,'','2026-01-11 13:55:03','2026-01-12 13:35:50'),(24,289,37,'ค่าตอบแทนพิเศษค่าจ้างเต็มขั้น',0.00,0.00,0.00,'','2026-01-11 13:55:03','2026-01-11 13:55:03'),(25,289,38,'ค่าตอบแทนพิเศษรายเดือนให้แก่เจ้าหน้าที่ผู้ปฎิบัติงานในพื้นที่จังหวัดชายแดนภาคใต้',0.00,0.00,0.00,'','2026-01-11 13:55:03','2026-01-11 13:55:03'),(26,289,35,'ค่าเช่าบ้าน',10.00,0.00,5000.00,'','2026-01-11 13:55:03','2026-01-12 15:32:21'),(27,289,40,'เงินสมทบกองทุนประกันสังคม',0.00,0.00,0.00,'','2026-01-11 13:55:03','2026-01-11 13:55:03'),(28,289,77,'เงินสมทบกองทุนเงินทดแทน',0.00,0.00,0.00,'','2026-01-11 13:55:03','2026-01-11 13:55:03'),(95,504,NULL,'ค่าวัสดุสำนักงาน',2.00,500.00,1000.00,NULL,'2026-08-22 15:31:55','2026-08-22 15:31:55'),(96,505,NULL,'ค่าวัสดุสำนักงาน',2.00,500.00,1000.00,NULL,'2026-08-22 15:32:08','2026-08-22 15:32:08'),(97,506,NULL,'test item',1.00,1.00,1.00,NULL,'2026-08-23 04:11:36','2026-08-23 04:11:36'),(98,507,NULL,'รายการทดสอบ',1.00,1.00,1.00,NULL,'2026-08-23 04:12:40','2026-08-23 04:12:40'),(99,508,NULL,'รายการทดสอบ',1.00,1.00,1.00,NULL,'2026-08-23 04:14:36','2026-08-23 04:14:36'),(102,511,NULL,'supplies',1.00,100.00,100.00,NULL,'2026-08-23 11:15:16','2026-08-23 11:15:16');
/*!40000 ALTER TABLE `budget_request_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `budget_requests`
--

DROP TABLE IF EXISTS `budget_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `budget_requests` (
  `id` int NOT NULL AUTO_INCREMENT,
  `fiscal_year` int NOT NULL COMMENT 'ปีงบประมาณ พ.ศ.',
  `request_title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'ชื่อคำของบประมาณ',
  `request_status` enum('draft','saved','confirmed','pending','approved','rejected') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'draft',
  `current_level` int DEFAULT NULL COMMENT 'ขั้นอนุมัติที่รออยู่ (NULL=ยังไม่เข้า chain)',
  `total_amount` decimal(15,2) DEFAULT NULL,
  `created_by` int NOT NULL COMMENT 'ผู้สร้างคำขอ',
  `org_id` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'วันที่สร้าง',
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'วันที่อัปเดต',
  `submitted_at` timestamp NULL DEFAULT NULL COMMENT 'วันที่ส่งอนุมัติ',
  `approved_at` timestamp NULL DEFAULT NULL COMMENT 'วันที่อนุมัติ',
  `rejected_at` timestamp NULL DEFAULT NULL COMMENT 'วันที่ไม่อนุมัติ',
  `rejected_reason` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT 'เหตุผลที่ไม่อนุมัติ',
  PRIMARY KEY (`id`),
  KEY `idx_fiscal_year` (`fiscal_year`),
  KEY `idx_request_status` (`request_status`),
  KEY `idx_created_by` (`created_by`),
  KEY `idx_dates` (`created_at`,`submitted_at`,`approved_at`),
  KEY `fk_budget_requests_org_id` (`org_id`),
  CONSTRAINT `budget_requests_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_budget_requests_org_id` FOREIGN KEY (`org_id`) REFERENCES `organizations` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=513 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='ตารางคำของบประมาณรายปี';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `budget_requests`
--

LOCK TABLES `budget_requests` WRITE;
/*!40000 ALTER TABLE `budget_requests` DISABLE KEYS */;
INSERT INTO `budget_requests` VALUES (5,2568,'Draft Request - Office Supplies','saved',NULL,50000.00,5,NULL,'2025-12-14 10:22:18','2026-01-11 14:30:38',NULL,NULL,NULL,NULL),(289,2569,'คำของบบุคลากร-2569','saved',NULL,6006020.00,2,3,'2026-01-10 09:13:36','2026-01-13 12:55:54',NULL,NULL,NULL,NULL),(290,2570,'คำของบบุคลากร-2570','draft',NULL,0.00,2,3,'2026-01-11 15:07:08','2026-01-11 15:07:08',NULL,NULL,NULL,NULL),(291,2570,'คำของบบุคลากร-2570','draft',NULL,0.00,2,3,'2026-01-11 15:38:15','2026-01-11 15:38:15',NULL,NULL,NULL,NULL),(504,2569,'คำขอทดสอบอนุมัติ 1787412711748','approved',NULL,1000.00,2,NULL,'2026-08-22 15:31:55','2026-08-22 15:31:58','2026-08-22 15:31:55','2026-08-22 15:31:58',NULL,NULL),(505,2569,'คำขอทดสอบปฏิเสธ 1787412725816','rejected',NULL,1000.00,2,NULL,'2026-08-22 15:32:08','2026-08-22 15:32:12','2026-08-22 15:32:10',NULL,'2026-08-22 15:32:12','งบประมาณไม่เพียงพอ'),(506,2569,'scratch debug','draft',NULL,1.00,2,1,'2026-08-23 04:11:36','2026-08-23 04:11:36',NULL,NULL,NULL,NULL),(507,2569,'scratch c2 ทดสอบ confirm ลบไฟล์','draft',NULL,1.00,2,1,'2026-08-23 04:12:40','2026-08-23 04:12:40',NULL,NULL,NULL,NULL),(508,2569,'scratch c2 ทดสอบ confirm ลบไฟล์','draft',NULL,1.00,2,1,'2026-08-23 04:14:36','2026-08-23 04:14:36',NULL,NULL,NULL,NULL),(511,2569,'draft test confirm delete','draft',NULL,100.00,2,1,'2026-08-23 11:15:15','2026-08-23 11:15:15',NULL,NULL,NULL,NULL);
/*!40000 ALTER TABLE `budget_requests` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `budget_targets`
--

DROP TABLE IF EXISTS `budget_targets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `budget_targets` (
  `id` int NOT NULL AUTO_INCREMENT,
  `target_type_id` int NOT NULL,
  `fiscal_year` int NOT NULL,
  `quarter` int DEFAULT NULL COMMENT 'NULL=เป้าหมายรายปี, 1-4=ไตรมาส',
  `organization_id` int DEFAULT NULL COMMENT 'NULL=ทุกหน่วยงาน',
  `category_id` int DEFAULT NULL COMMENT 'NULL=ทุกหมวดหมู่',
  `target_percent` decimal(5,2) DEFAULT NULL COMMENT 'เป้าหมาย %',
  `target_amount` decimal(15,2) DEFAULT NULL COMMENT 'เป้าหมายจำนวนเงิน',
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_by` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_budget_targets` (`target_type_id`,`fiscal_year`,`quarter`,`organization_id`,`category_id`),
  KEY `idx_budget_targets_year` (`fiscal_year`),
  KEY `fk_budget_targets_org` (`organization_id`),
  KEY `fk_budget_targets_category` (`category_id`),
  KEY `fk_budget_targets_user` (`created_by`),
  CONSTRAINT `fk_budget_targets_category` FOREIGN KEY (`category_id`) REFERENCES `budget_categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_budget_targets_org` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_budget_targets_type` FOREIGN KEY (`target_type_id`) REFERENCES `target_types` (`id`),
  CONSTRAINT `fk_budget_targets_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='เป้าหมายงบประมาณ';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `budget_targets`
--

LOCK TABLES `budget_targets` WRITE;
/*!40000 ALTER TABLE `budget_targets` DISABLE KEYS */;
/*!40000 ALTER TABLE `budget_targets` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `budget_trackings`
--

DROP TABLE IF EXISTS `budget_trackings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `budget_trackings` (
  `id` int NOT NULL AUTO_INCREMENT,
  `disbursement_record_id` int DEFAULT NULL,
  `budget_type_id` int DEFAULT NULL,
  `plan_id` int DEFAULT NULL,
  `project_id` int DEFAULT NULL,
  `activity_id` int DEFAULT NULL,
  `expense_type_id` int DEFAULT NULL,
  `expense_group_id` int DEFAULT NULL,
  `expense_item_id` int DEFAULT NULL,
  `fiscal_year` int NOT NULL,
  `record_month` int DEFAULT NULL,
  `organization_id` int DEFAULT NULL,
  `budget_category_item_id` int DEFAULT NULL,
  `allocated` decimal(15,2) DEFAULT NULL,
  `transfer` decimal(15,2) DEFAULT NULL,
  `disbursed` decimal(15,2) DEFAULT NULL,
  `pending` decimal(15,2) DEFAULT NULL,
  `po` decimal(15,2) DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_tracking` (`fiscal_year`,`budget_category_item_id`),
  UNIQUE KEY `uidx_record_item` (`disbursement_record_id`,`expense_item_id`),
  KEY `idx_trackings_budget_type` (`budget_type_id`),
  KEY `idx_trackings_plan` (`plan_id`),
  KEY `idx_trackings_project` (`project_id`),
  KEY `idx_trackings_activity` (`activity_id`),
  KEY `idx_trackings_expense_type` (`expense_type_id`),
  KEY `idx_trackings_expense_group` (`expense_group_id`),
  KEY `idx_trackings_expense_item` (`expense_item_id`),
  KEY `idx_disbursement_record` (`disbursement_record_id`),
  KEY `fk_budget_trackings_organization_id` (`organization_id`),
  KEY `fk_budget_trackings_budget_category_item_id` (`budget_category_item_id`),
  KEY `idx_trackings_month` (`record_month`),
  CONSTRAINT `fk_budget_trackings_budget_category_item_id` FOREIGN KEY (`budget_category_item_id`) REFERENCES `budget_category_items` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_budget_trackings_disbursement_record` FOREIGN KEY (`disbursement_record_id`) REFERENCES `disbursement_records` (`id`),
  CONSTRAINT `fk_budget_trackings_organization_id` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_trackings_activity` FOREIGN KEY (`activity_id`) REFERENCES `activities` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_trackings_budget_type` FOREIGN KEY (`budget_type_id`) REFERENCES `budget_types` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_trackings_expense_group` FOREIGN KEY (`expense_group_id`) REFERENCES `expense_groups` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_trackings_expense_item` FOREIGN KEY (`expense_item_id`) REFERENCES `expense_items` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_trackings_expense_type` FOREIGN KEY (`expense_type_id`) REFERENCES `expense_types` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_trackings_plan` FOREIGN KEY (`plan_id`) REFERENCES `plans` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_trackings_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=278 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `budget_trackings`
--

LOCK TABLES `budget_trackings` WRITE;
/*!40000 ALTER TABLE `budget_trackings` DISABLE KEYS */;
INSERT INTO `budget_trackings` VALUES (57,1,NULL,NULL,NULL,31,1,1,15,2569,10,3,NULL,0.00,0.00,0.00,0.00,0.00,'2026-01-04 18:35:42'),(93,1,NULL,NULL,NULL,31,1,1,9,2569,10,3,NULL,0.00,0.00,0.00,0.00,0.00,'2026-01-06 11:45:41'),(94,1,NULL,NULL,NULL,31,1,1,10,2569,10,3,NULL,0.00,0.00,0.00,0.00,0.00,'2026-01-06 11:45:41'),(95,1,NULL,NULL,NULL,31,1,1,13,2569,10,3,NULL,0.00,0.00,0.00,0.00,0.00,'2026-01-06 11:45:41'),(96,1,NULL,NULL,NULL,31,1,1,14,2569,10,3,NULL,0.00,0.00,0.00,0.00,0.00,'2026-01-06 11:45:41'),(97,1,NULL,NULL,NULL,31,1,1,16,2569,10,3,NULL,0.00,0.00,0.00,0.00,0.00,'2026-01-06 11:45:41'),(98,1,NULL,NULL,NULL,31,1,1,6,2569,10,3,NULL,0.00,0.00,0.00,0.00,0.00,'2026-01-06 11:45:41'),(99,1,NULL,NULL,NULL,31,1,1,7,2569,10,3,NULL,0.00,0.00,0.00,0.00,0.00,'2026-01-06 11:45:41'),(100,1,NULL,NULL,NULL,31,1,1,20,2569,10,3,NULL,0.00,0.00,0.00,0.00,0.00,'2026-01-06 11:45:41'),(101,1,NULL,NULL,NULL,31,1,1,21,2569,10,3,NULL,0.00,0.00,0.00,0.00,0.00,'2026-01-06 11:45:41'),(102,1,NULL,NULL,NULL,31,1,1,17,2569,10,3,NULL,0.00,0.00,0.00,0.00,0.00,'2026-01-06 11:45:41'),(103,1,NULL,NULL,NULL,31,1,1,18,2569,10,3,NULL,0.00,0.00,0.00,0.00,0.00,'2026-01-06 11:45:41'),(104,1,NULL,NULL,NULL,31,1,1,19,2569,10,3,NULL,0.00,0.00,0.00,0.00,0.00,'2026-01-06 11:45:41'),(105,1,NULL,NULL,NULL,31,1,1,2,2569,10,3,NULL,100.00,0.00,80.00,0.00,0.00,'2026-01-06 11:45:41'),(106,1,NULL,NULL,NULL,31,1,1,3,2569,10,3,NULL,0.00,0.00,0.00,0.00,0.00,'2026-01-06 11:45:41'),(107,1,NULL,NULL,NULL,31,1,1,23,2569,10,3,NULL,0.00,0.00,0.00,0.00,0.00,'2026-01-06 11:45:41'),(108,1,NULL,NULL,NULL,31,1,1,26,2569,10,3,NULL,0.00,0.00,0.00,0.00,0.00,'2026-01-06 11:45:41'),(109,1,NULL,NULL,NULL,31,1,1,27,2569,10,3,NULL,0.00,0.00,0.00,0.00,0.00,'2026-01-06 11:45:41'),(110,1,NULL,NULL,NULL,31,1,1,28,2569,10,3,NULL,0.00,0.00,0.00,0.00,0.00,'2026-01-06 11:45:41'),(111,1,NULL,NULL,NULL,31,1,1,24,2569,10,3,NULL,0.00,0.00,0.00,0.00,0.00,'2026-01-06 11:45:41'),(112,1,NULL,NULL,NULL,31,1,2,30,2569,10,3,NULL,5000000.00,0.00,0.00,0.00,0.00,'2026-01-13 12:12:15'),(113,1,NULL,NULL,NULL,31,1,2,31,2569,10,3,NULL,0.00,0.00,0.00,0.00,0.00,'2026-01-06 11:45:41'),(114,1,NULL,NULL,NULL,31,1,2,33,2569,10,3,NULL,0.00,0.00,0.00,0.00,0.00,'2026-01-06 11:45:41'),(207,3,NULL,NULL,NULL,31,1,1,2,2569,11,1,NULL,100.00,0.00,100.00,0.00,0.00,'2026-08-22 15:59:50'),(208,3,NULL,NULL,NULL,31,1,1,3,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(209,3,NULL,NULL,NULL,31,1,1,5,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(210,3,NULL,NULL,NULL,31,1,1,6,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(211,3,NULL,NULL,NULL,31,1,1,7,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(212,3,NULL,NULL,NULL,31,1,1,8,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(213,3,NULL,NULL,NULL,31,1,1,9,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(214,3,NULL,NULL,NULL,31,1,1,10,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(215,3,NULL,NULL,NULL,31,1,1,13,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(216,3,NULL,NULL,NULL,31,1,1,14,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(217,3,NULL,NULL,NULL,31,1,1,16,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(218,3,NULL,NULL,NULL,31,1,1,17,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(219,3,NULL,NULL,NULL,31,1,1,18,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(220,3,NULL,NULL,NULL,31,1,1,19,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(221,3,NULL,NULL,NULL,31,1,1,20,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(222,3,NULL,NULL,NULL,31,1,1,21,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(223,3,NULL,NULL,NULL,31,1,1,22,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(224,3,NULL,NULL,NULL,31,1,1,23,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(225,3,NULL,NULL,NULL,31,1,1,24,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(226,3,NULL,NULL,NULL,31,1,1,25,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(227,3,NULL,NULL,NULL,31,1,1,26,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(228,3,NULL,NULL,NULL,31,1,1,27,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(229,3,NULL,NULL,NULL,31,1,1,28,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(230,3,NULL,NULL,NULL,31,1,2,29,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(231,3,NULL,NULL,NULL,31,1,2,30,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(232,3,NULL,NULL,NULL,31,1,2,31,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(233,3,NULL,NULL,NULL,31,1,2,32,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(234,3,NULL,NULL,NULL,31,1,2,33,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(235,3,NULL,NULL,NULL,31,2,3,34,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(236,3,NULL,NULL,NULL,31,2,3,35,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(237,3,NULL,NULL,NULL,31,2,3,36,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(238,3,NULL,NULL,NULL,31,2,3,37,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(239,3,NULL,NULL,NULL,31,2,3,38,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(240,3,NULL,NULL,NULL,31,2,3,39,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(241,3,NULL,NULL,NULL,31,2,3,40,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(242,3,NULL,NULL,NULL,31,2,3,41,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(243,3,NULL,NULL,NULL,31,2,3,42,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(244,3,NULL,NULL,NULL,31,2,3,43,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(245,3,NULL,NULL,NULL,31,2,3,44,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(246,3,NULL,NULL,NULL,31,2,3,45,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(247,3,NULL,NULL,NULL,31,2,3,46,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(248,3,NULL,NULL,NULL,31,2,3,47,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(249,3,NULL,NULL,NULL,31,2,3,48,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(250,3,NULL,NULL,NULL,31,2,3,49,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(251,3,NULL,NULL,NULL,31,2,3,50,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(252,3,NULL,NULL,NULL,31,2,3,51,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(253,3,NULL,NULL,NULL,31,2,3,52,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(254,3,NULL,NULL,NULL,31,2,3,53,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(255,3,NULL,NULL,NULL,31,2,3,54,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(256,3,NULL,NULL,NULL,31,2,3,55,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(257,3,NULL,NULL,NULL,31,2,3,56,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(258,3,NULL,NULL,NULL,31,2,3,57,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(259,3,NULL,NULL,NULL,31,2,3,58,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(260,3,NULL,NULL,NULL,31,2,3,59,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(261,3,NULL,NULL,NULL,31,2,3,60,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(262,3,NULL,NULL,NULL,31,2,3,61,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(263,3,NULL,NULL,NULL,31,2,3,62,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(264,3,NULL,NULL,NULL,31,2,3,63,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(265,3,NULL,NULL,NULL,31,2,3,64,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(266,3,NULL,NULL,NULL,31,2,3,65,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(267,3,NULL,NULL,NULL,31,2,3,66,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(268,3,NULL,NULL,NULL,31,2,3,67,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(269,3,NULL,NULL,NULL,31,2,3,68,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(270,3,NULL,NULL,NULL,31,2,3,69,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(271,3,NULL,NULL,NULL,31,2,3,70,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(272,3,NULL,NULL,NULL,31,3,5,71,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(273,3,NULL,NULL,NULL,31,3,5,72,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(274,3,NULL,NULL,NULL,31,3,5,73,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(275,3,NULL,NULL,NULL,31,3,5,74,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(276,3,NULL,NULL,NULL,31,3,5,75,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50'),(277,3,NULL,NULL,NULL,31,2,3,77,2569,11,1,NULL,0.00,0.00,0.00,0.00,0.00,'2026-08-22 15:59:50');
/*!40000 ALTER TABLE `budget_trackings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `budget_transactions`
--

DROP TABLE IF EXISTS `budget_transactions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `budget_transactions` (
  `id` int NOT NULL AUTO_INCREMENT,
  `budget_id` int NOT NULL,
  `transaction_type` enum('allocation','expenditure','transfer_in','transfer_out','adjustment') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `reference_document` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_by` int NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `created_by` (`created_by`),
  KEY `idx_budget_id` (`budget_id`),
  KEY `idx_transaction_type` (`transaction_type`),
  KEY `idx_created_at` (`created_at`),
  KEY `idx_budget_transactions_budget_type` (`budget_id`,`transaction_type`),
  CONSTRAINT `budget_transactions_ibfk_1` FOREIGN KEY (`budget_id`) REFERENCES `budgets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `budget_transactions_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `budget_transactions`
--

LOCK TABLES `budget_transactions` WRITE;
/*!40000 ALTER TABLE `budget_transactions` DISABLE KEYS */;
INSERT INTO `budget_transactions` VALUES (1,1,'expenditure',1000.00,'ทดสอบ',NULL,1,'2025-12-13 04:18:05'),(2,1,'expenditure',5000.00,'ทดสอบ ปีงบ 2569',NULL,1,'2025-10-15 04:18:05');
/*!40000 ALTER TABLE `budget_transactions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `budget_types`
--

DROP TABLE IF EXISTS `budget_types`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `budget_types` (
  `id` int NOT NULL AUTO_INCREMENT,
  `code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name_th` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `sort_order` int DEFAULT '0',
  `is_active` tinyint(1) DEFAULT '1',
  `deleted_at` timestamp NULL DEFAULT NULL COMMENT 'Soft delete',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` int DEFAULT NULL COMMENT 'ผู้สร้าง',
  `updated_by` int DEFAULT NULL COMMENT 'ผู้แก้ไขล่าสุด',
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  KEY `idx_budget_types_deleted` (`deleted_at`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='ประเภทงบประมาณ';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `budget_types`
--

LOCK TABLES `budget_types` WRITE;
/*!40000 ALTER TABLE `budget_types` DISABLE KEYS */;
INSERT INTO `budget_types` VALUES (1,'BT-a1e23f','งบประมาณรายจ่ายบุคลากร',NULL,NULL,0,1,NULL,'2026-01-01 07:42:31','2026-01-01 07:42:31',NULL,NULL),(2,'BT-50999c','งบประมาณรายจ่ายของหน่วยรับงบประมาณ',NULL,NULL,0,1,NULL,'2026-01-01 07:42:31','2026-01-01 07:42:31',NULL,NULL),(3,'BT-baf098','งบประมาณรายจ่ายบูรณาการ',NULL,NULL,0,1,NULL,'2026-01-01 07:42:31','2026-01-01 07:42:31',NULL,NULL);
/*!40000 ALTER TABLE `budget_types` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `budgets`
--

DROP TABLE IF EXISTS `budgets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `budgets` (
  `id` int NOT NULL AUTO_INCREMENT,
  `budget_type_id` int DEFAULT NULL COMMENT 'ประเภทงบประมาณ',
  `plan_id` int DEFAULT NULL COMMENT 'แผนงาน',
  `project_id` int DEFAULT NULL COMMENT 'ผลผลิต/โครงการ',
  `activity_id` int DEFAULT NULL COMMENT 'กิจกรรม',
  `expense_type_id` int DEFAULT NULL COMMENT 'ประเภทรายจ่าย',
  `expense_group_id` int DEFAULT NULL COMMENT 'กลุ่มรายจ่าย',
  `expense_item_id` int DEFAULT NULL COMMENT 'รายการรายจ่าย',
  `category_id` int NOT NULL,
  `fiscal_year` int NOT NULL DEFAULT '2568',
  `allocated_amount` decimal(15,2) DEFAULT NULL,
  `spent_amount` decimal(15,2) DEFAULT NULL,
  `target_amount` decimal(15,2) DEFAULT NULL,
  `transfer_in` decimal(15,2) DEFAULT NULL,
  `transfer_out` decimal(15,2) DEFAULT NULL,
  `created_by` int DEFAULT NULL,
  `approved_by` int DEFAULT NULL,
  `status` enum('draft','submitted','approved','rejected') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'draft',
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `approved_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_category_fiscal_year` (`category_id`,`fiscal_year`),
  KEY `created_by` (`created_by`),
  KEY `approved_by` (`approved_by`),
  KEY `idx_fiscal_year` (`fiscal_year`),
  KEY `idx_status` (`status`),
  KEY `idx_budgets_category_year` (`category_id`,`fiscal_year`),
  KEY `idx_budgets_type` (`budget_type_id`),
  KEY `idx_budgets_plan` (`plan_id`),
  KEY `idx_budgets_project` (`project_id`),
  KEY `idx_budgets_activity` (`activity_id`),
  KEY `idx_budgets_expense_type` (`expense_type_id`),
  KEY `idx_budgets_expense_group` (`expense_group_id`),
  KEY `idx_budgets_expense_item` (`expense_item_id`),
  CONSTRAINT `budgets_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `budget_categories` (`id`),
  CONSTRAINT `budgets_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
  CONSTRAINT `budgets_ibfk_3` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_budgets_activity` FOREIGN KEY (`activity_id`) REFERENCES `activities` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_budgets_expense_group` FOREIGN KEY (`expense_group_id`) REFERENCES `expense_groups` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_budgets_expense_item` FOREIGN KEY (`expense_item_id`) REFERENCES `expense_items` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_budgets_expense_type` FOREIGN KEY (`expense_type_id`) REFERENCES `expense_types` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_budgets_plan` FOREIGN KEY (`plan_id`) REFERENCES `plans` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_budgets_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_budgets_type` FOREIGN KEY (`budget_type_id`) REFERENCES `budget_types` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `budgets`
--

LOCK TABLES `budgets` WRITE;
/*!40000 ALTER TABLE `budgets` DISABLE KEYS */;
INSERT INTO `budgets` VALUES (1,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2,2568,5000000.00,3201000.00,4800000.00,0.00,0.00,1,NULL,'approved','งบประมาณเงินเดือนคณาละดับที่ 1 และ 2','2025-12-12 16:16:48','2025-12-13 04:18:05',NULL),(2,NULL,NULL,NULL,NULL,NULL,NULL,NULL,3,2568,2000000.00,1500000.00,1900000.00,0.00,0.00,1,NULL,'approved','ค่าจ้างประจำพนักงานชั่วคราว','2025-12-12 16:16:48','2025-12-12 16:16:48',NULL),(3,NULL,NULL,NULL,NULL,NULL,NULL,NULL,6,2568,3000000.00,2800000.00,2900000.00,0.00,0.00,1,NULL,'approved','อัตราเงินเดือนตามโครงเดิม','2025-12-12 16:16:48','2025-12-12 16:16:48',NULL),(4,NULL,NULL,NULL,NULL,NULL,NULL,NULL,7,2568,3500000.00,1200000.00,3300000.00,0.00,0.00,1,NULL,'approved','อัตราเงินเดือนตามโครงใหม่','2025-12-12 16:16:48','2025-12-12 16:16:48',NULL),(5,NULL,NULL,NULL,NULL,NULL,NULL,NULL,8,2568,1500000.00,800000.00,1400000.00,0.00,0.00,1,NULL,'approved','เงินประจำตำแหน่งรวมทุกระดับ','2025-12-12 16:16:48','2025-12-12 16:16:48',NULL),(6,NULL,NULL,NULL,NULL,NULL,NULL,NULL,1,2568,500000.00,0.00,0.00,0.00,0.00,1,NULL,'draft',NULL,'2025-12-13 04:18:06','2025-12-13 04:18:06',NULL);
/*!40000 ALTER TABLE `budgets` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `disbursement_records`
--

DROP TABLE IF EXISTS `disbursement_records`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `disbursement_records` (
  `id` int NOT NULL AUTO_INCREMENT,
  `session_id` int NOT NULL,
  `activity_id` int NOT NULL,
  `status` enum('draft','completed') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'draft',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `revision` int NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `session_activity` (`session_id`,`activity_id`),
  KEY `activity_id` (`activity_id`),
  CONSTRAINT `disbursement_records_ibfk_1` FOREIGN KEY (`session_id`) REFERENCES `disbursement_sessions` (`id`),
  CONSTRAINT `disbursement_records_ibfk_2` FOREIGN KEY (`activity_id`) REFERENCES `activities` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `disbursement_records`
--

LOCK TABLES `disbursement_records` WRITE;
/*!40000 ALTER TABLE `disbursement_records` DISABLE KEYS */;
INSERT INTO `disbursement_records` VALUES (1,14,31,'completed','2026-01-03 22:32:30','2026-01-13 12:12:15',0),(3,16,31,'completed','2026-08-22 15:59:46','2026-08-22 15:59:50',0);
/*!40000 ALTER TABLE `disbursement_records` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `disbursement_sessions`
--

DROP TABLE IF EXISTS `disbursement_sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `disbursement_sessions` (
  `id` int NOT NULL AUTO_INCREMENT,
  `organization_id` int NOT NULL,
  `fiscal_year` int NOT NULL,
  `record_month` tinyint NOT NULL COMMENT '1-12',
  `record_date` date NOT NULL,
  `created_by` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `org_year_month` (`organization_id`,`fiscal_year`,`record_month`),
  CONSTRAINT `disbursement_sessions_ibfk_1` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=17 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `disbursement_sessions`
--

LOCK TABLES `disbursement_sessions` WRITE;
/*!40000 ALTER TABLE `disbursement_sessions` DISABLE KEYS */;
INSERT INTO `disbursement_sessions` VALUES (4,1,2568,12,'2025-12-30',2,'2025-12-30 15:37:08','2025-12-30 15:37:08'),(5,12,2568,12,'2025-12-30',2,'2025-12-30 15:45:18','2025-12-30 15:45:18'),(12,1,2568,1,'2026-01-01',2,'2026-01-01 10:09:37','2026-01-01 10:09:37'),(13,3,2568,10,'2026-01-01',2,'2026-01-01 10:11:23','2026-01-01 10:11:23'),(14,3,2569,10,'2026-01-01',2,'2026-01-01 10:27:26','2026-01-01 10:27:26'),(16,1,2569,11,'2026-08-22',2,'2026-08-22 15:59:41','2026-08-22 15:59:41');
/*!40000 ALTER TABLE `disbursement_sessions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `districts`
--

DROP TABLE IF EXISTS `districts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `districts` (
  `id` int NOT NULL AUTO_INCREMENT,
  `province_id` int NOT NULL COMMENT 'FK: provinces.id',
  `code` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'รหัสอำเภอมาตรฐาน 4 หลัก (2 หลักแรก = รหัสจังหวัด)',
  `name_th` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name_en` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sort_order` int DEFAULT '0' COMMENT 'ลำดับตามรหัส 2 หลักท้าย (เมือง = 1)',
  `is_active` tinyint(1) DEFAULT '1',
  `deleted_at` timestamp NULL DEFAULT NULL COMMENT 'Soft delete',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` int DEFAULT NULL COMMENT 'ผู้สร้าง',
  `updated_by` int DEFAULT NULL COMMENT 'ผู้แก้ไขล่าสุด',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_districts_code` (`code`),
  KEY `idx_districts_province` (`province_id`),
  KEY `idx_districts_deleted` (`deleted_at`),
  CONSTRAINT `fk_districts_province` FOREIGN KEY (`province_id`) REFERENCES `provinces` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=929 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='อำเภอ/เขต';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `districts`
--

LOCK TABLES `districts` WRITE;
/*!40000 ALTER TABLE `districts` DISABLE KEYS */;
INSERT INTO `districts` VALUES (1,1,'1001','พระนคร','Phra Nakhon',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(2,1,'1002','ดุสิต','Dusit',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(3,1,'1003','หนองจอก','Nong Chok',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(4,1,'1004','บางรัก','Bang Rak',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(5,1,'1005','บางเขน','Bang Khen',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(6,1,'1006','บางกะปิ','Bang Kapi',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(7,1,'1007','ปทุมวัน','Pathum Wan',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(8,1,'1008','ป้อมปราบศัตรูพ่าย','Pom Prap Sattru Phai',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(9,1,'1009','พระโขนง','Phra Khanong',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(10,1,'1010','มีนบุรี','Min Buri',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(11,1,'1011','ลาดกระบัง','Lat Krabang',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(12,1,'1012','ยานนาวา','Yan Nawa',12,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(13,1,'1013','สัมพันธวงศ์','Samphanthawong',13,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(14,1,'1014','พญาไท','Phaya Thai',14,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(15,1,'1015','ธนบุรี','Thon Buri',15,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(16,1,'1016','บางกอกใหญ่','Bangkok Yai',16,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(17,1,'1017','ห้วยขวาง','Huai Khwang',17,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(18,1,'1018','คลองสาน','Khlong San',18,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(19,1,'1019','ตลิ่งชัน','Taling Chan',19,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(20,1,'1020','บางกอกน้อย','Bangkok Noi',20,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(21,1,'1021','บางขุนเทียน','Bang Khun Thian',21,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(22,1,'1022','ภาษีเจริญ','Phasi Charoen',22,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(23,1,'1023','หนองแขม','Nong Khaem',23,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(24,1,'1024','ราษฎร์บูรณะ','Rat Burana',24,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(25,1,'1025','บางพลัด','Bang Phlat',25,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(26,1,'1026','ดินแดง','Din Daeng',26,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(27,1,'1027','บึงกุ่ม','Bueng Kum',27,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(28,1,'1028','สาทร','Sathon',28,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(29,1,'1029','บางซื่อ','Bang Sue',29,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(30,1,'1030','จตุจักร','Chatuchak',30,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(31,1,'1031','บางคอแหลม','Bang Kho Laem',31,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(32,1,'1032','ประเวศ','Prawet',32,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(33,1,'1033','คลองเตย','Khlong Toei',33,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(34,1,'1034','สวนหลวง','Suan Luang',34,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(35,1,'1035','จอมทอง','Chom Thong',35,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(36,1,'1036','ดอนเมือง','Don Mueang',36,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(37,1,'1037','ราชเทวี','Ratchathewi',37,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(38,1,'1038','ลาดพร้าว','Lat Phrao',38,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(39,1,'1039','วัฒนา','Vadhana',39,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(40,1,'1040','บางแค','Bang Khae',40,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(41,1,'1041','หลักสี่','Lak Si',41,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(42,1,'1042','สายไหม','Sai Mai',42,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(43,1,'1043','คันนายาว','Khan Na Yao',43,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(44,1,'1044','สะพานสูง','Saphan Sung',44,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(45,1,'1045','วังทองหลาง','Wang Thonglang',45,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(46,1,'1046','คลองสามวา','Khlong Sam Wa',46,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(47,1,'1047','บางนา','Bang Na',47,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(48,1,'1048','ทวีวัฒนา','Thawi Watthana',48,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(49,1,'1049','ทุ่งครุ','Thung Khru',49,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(50,1,'1050','บางบอน','Bang Bon',50,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(51,154,'1101','เมืองสมุทรปราการ','Mueang Samut Prakan',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(52,154,'1102','บางบ่อ','Bang Bo',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(53,154,'1103','บางพลี','Bang Phli',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(54,154,'1104','พระประแดง','Phra Pradaeng',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(55,154,'1105','พระสมุทรเจดีย์','Phra Samut Chedi',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(56,154,'1106','บางเสาธง','Bang Sao Thong',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(57,155,'1201','เมืองนนทบุรี','Mueang Nonthaburi',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(58,155,'1202','บางกรวย','Bang Kruai',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(59,155,'1203','บางใหญ่','Bang Yai',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(60,155,'1204','บางบัวทอง','Bang Bua Thong',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(61,155,'1205','ไทรน้อย','Sai Noi',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(62,155,'1206','ปากเกร็ด','Pak Kret',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(63,156,'1301','เมืองปทุมธานี','Mueang Pathum Thani',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(64,156,'1302','คลองหลวง','Khlong Luang',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(65,156,'1303','ธัญบุรี','Thanyaburi',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(66,156,'1304','หนองเสือ','Nong Suea',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(67,156,'1305','ลาดหลุมแก้ว','Lat Lum Kaeo',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(68,156,'1306','ลำลูกกา','Lam Luk Ka',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(69,156,'1307','สามโคก','Sam Khok',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(70,157,'1401','พระนครศรีอยุธยา','Phra Nakhon Si Ayutthaya',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(71,157,'1402','ท่าเรือ','Tha Ruea',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(72,157,'1403','นครหลวง','Nakhon Luang',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(73,157,'1404','บางไทร','Bang Sai',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(74,157,'1405','บางบาล','Bang Ban',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(75,157,'1406','บางปะอิน','Bang Pa-in',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(76,157,'1407','บางปะหัน','Bang Pahan',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(77,157,'1408','ผักไห่','Phak Hai',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(78,157,'1409','ภาชี','Phachi',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(79,157,'1410','ลาดบัวหลวง','Lat Bua Luang',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(80,157,'1411','วังน้อย','Wang Noi',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(81,157,'1412','เสนา','Sena',12,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(82,157,'1413','บางซ้าย','Bang Sai',13,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(83,157,'1414','อุทัย','Uthai',14,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(84,157,'1415','มหาราช','Maha Rat',15,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(85,157,'1416','บ้านแพรก','Ban Phraek',16,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(86,158,'1501','เมืองอ่างทอง','Mueang Ang Thong',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(87,158,'1502','ไชโย','Chaiyo',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(88,158,'1503','ป่าโมก','Pa Mok',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(89,158,'1504','โพธิ์ทอง','Pho Thong',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(90,158,'1505','แสวงหา','Sawaeng Ha',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(91,158,'1506','วิเศษชัยชาญ','Wiset Chai Chan',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(92,158,'1507','สามโก้','Samko',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(93,159,'1601','เมืองลพบุรี','Mueang Lop Buri',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(94,159,'1602','พัฒนานิคม','Phatthana Nikhom',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(95,159,'1603','โคกสำโรง','Khok Samrong',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(96,159,'1604','ชัยบาดาล','Chai Badan',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(97,159,'1605','ท่าวุ้ง','Tha Wung',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(98,159,'1606','บ้านหมี่','Ban Mi',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(99,159,'1607','ท่าหลวง','Tha Luang',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(100,159,'1608','สระโบสถ์','Sa Bot',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(101,159,'1609','โคกเจริญ','Khok Charoen',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(102,159,'1610','ลำสนธิ','Lam Sonthi',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(103,159,'1611','หนองม่วง','Nong Muang',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(104,160,'1701','เมืองสิงห์บุรี','Mueang Sing Buri',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(105,160,'1702','บางระจัน','Bang Rachan',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(106,160,'1703','ค่ายบางระจัน','Khai Bang Rachan',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(107,160,'1704','พรหมบุรี','Phrom Buri',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(108,160,'1705','ท่าช้าง','Tha Chang',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(109,160,'1706','อินทร์บุรี','In Buri',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(110,161,'1801','เมืองชัยนาท','Mueang Chai Nat',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(111,161,'1802','มโนรมย์','Manorom',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(112,161,'1803','วัดสิงห์','Wat Sing',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(113,161,'1804','สรรพยา','Sapphaya',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(114,161,'1805','สรรคบุรี','Sankhaburi',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(115,161,'1806','หันคา','Hankha',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(116,161,'1807','หนองมะโมง','Nong Mamong',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(117,161,'1808','เนินขาม','Noen Kham',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(118,162,'1901','เมืองสระบุรี','Mueang Saraburi',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(119,162,'1902','แก่งคอย','Kaeng Khoi',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(120,162,'1903','หนองแค','Nong Khae',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(121,162,'1904','วิหารแดง','Wihan Daeng',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(122,162,'1905','หนองแซง','Nong Saeng',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(123,162,'1906','บ้านหมอ','Ban Mo',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(124,162,'1907','ดอนพุด','Don Phut',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(125,162,'1908','หนองโดน','Nong Don',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(126,162,'1909','พระพุทธบาท','Phra Phutthabat',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(127,162,'1910','เสาไห้','Sao Hai',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(128,162,'1911','มวกเหล็ก','Muak Lek',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(129,162,'1912','วังม่วง','Wang Muang',12,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(130,162,'1913','เฉลิมพระเกียรติ','Chaloem Phra Kiat',13,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(131,163,'2001','เมืองชลบุรี','Mueang Chon Buri',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(132,163,'2002','บ้านบึง','Ban Bueng',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(133,163,'2003','หนองใหญ่','Nong Yai',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(134,163,'2004','บางละมุง','Bang Lamung',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(135,163,'2005','พานทอง','Phan Thong',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(136,163,'2006','พนัสนิคม','Phanat Nikhom',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(137,163,'2007','ศรีราชา','Si Racha',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(138,163,'2008','เกาะสีชัง','Ko Sichang',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(139,163,'2009','สัตหีบ','Sattahip',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(140,163,'2010','บ่อทอง','Bo Thong',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(141,163,'2011','เกาะจันทร์','Ko Chan',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(142,164,'2101','เมืองระยอง','Mueang Rayong',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(143,164,'2102','บ้านฉาง','Ban Chang',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(144,164,'2103','แกลง','Klaeng',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(145,164,'2104','วังจันทร์','Wang Chan',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(146,164,'2105','บ้านค่าย','Ban Khai',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(147,164,'2106','ปลวกแดง','Pluak Daeng',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(148,164,'2107','เขาชะเมา','Khao Chamao',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(149,164,'2108','นิคมพัฒนา','Nikhom Phatthana',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(150,165,'2201','เมืองจันทบุรี','Mueang Chanthaburi',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(151,165,'2202','ขลุง','Khlung',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(152,165,'2203','ท่าใหม่','Tha Mai',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(153,165,'2204','โป่งน้ำร้อน','Pong Nam Ron',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(154,165,'2205','มะขาม','Makham',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(155,165,'2206','แหลมสิงห์','Laem Sing',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(156,165,'2207','สอยดาว','Soi Dao',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(157,165,'2208','แก่งหางแมว','Kaeng Hang Maeo',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(158,165,'2209','นายายอาม','Na Yai Am',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(159,165,'2210','เขาคิชฌกูฏ','Khao Khitchakut',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(160,166,'2301','เมืองตราด','Mueang Trat',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(161,166,'2302','คลองใหญ่','Khlong Yai',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(162,166,'2303','เขาสมิง','Khao Saming',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(163,166,'2304','บ่อไร่','Bo Rai',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(164,166,'2305','แหลมงอบ','Laem Ngop',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(165,166,'2306','เกาะกูด','Ko Kut',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(166,166,'2307','เกาะช้าง','Ko Chang',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(167,167,'2401','เมืองฉะเชิงเทรา','Mueang Chachoengsao',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(168,167,'2402','บางคล้า','Bang Khla',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(169,167,'2403','บางน้ำเปรี้ยว','Bang Nam Priao',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(170,167,'2404','บางปะกง','Bang Pakong',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(171,167,'2405','บ้านโพธิ์','Ban Pho',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(172,167,'2406','พนมสารคาม','Phanom Sarakham',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(173,167,'2407','ราชสาส์น','Ratchasan',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(174,167,'2408','สนามชัยเขต','Sanam Chai Khet',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(175,167,'2409','แปลงยาว','Plaeng Yao',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(176,167,'2410','ท่าตะเกียบ','Tha Takiap',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(177,167,'2411','คลองเขื่อน','Khlong Khuean',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(178,168,'2501','เมืองปราจีนบุรี','Mueang Prachin Buri',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(179,168,'2502','กบินทร์บุรี','Kabin Buri',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(180,168,'2503','นาดี','Na Di',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(181,168,'2506','บ้านสร้าง','Ban Sang',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(182,168,'2507','ประจันตคาม','Prachantakham',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(183,168,'2508','ศรีมหาโพธิ','Si Maha Phot',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(184,168,'2509','ศรีมโหสถ','Si Mahosot',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(185,169,'2601','เมืองนครนายก','Mueang Nakhon Nayok',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(186,169,'2602','ปากพลี','Pak Phli',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(187,169,'2603','บ้านนา','Ban Na',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(188,169,'2604','องครักษ์','Ongkharak',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(189,170,'2701','เมืองสระแก้ว','Mueang Sa Kaeo',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(190,170,'2702','คลองหาด','Khlong Hat',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(191,170,'2703','ตาพระยา','Ta Phraya',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(192,170,'2704','วังน้ำเย็น','Wang Nam Yen',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(193,170,'2705','วัฒนานคร','Watthana Nakhon',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(194,170,'2706','อรัญประเทศ','Aranyaprathet',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(195,170,'2707','เขาฉกรรจ์','Khao Chakan',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(196,170,'2708','โคกสูง','Khok Sung',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(197,170,'2709','วังสมบูรณ์','Wang Sombun',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(198,171,'3001','เมืองนครราชสีมา','Mueang Nakhon Ratchasima',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(199,171,'3002','ครบุรี','Khon Buri',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(200,171,'3003','เสิงสาง','Soeng Sang',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(201,171,'3004','คง','Khong',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(202,171,'3005','บ้านเหลื่อม','Ban Lueam',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(203,171,'3006','จักราช','Chakkarat',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(204,171,'3007','โชคชัย','Chok Chai',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(205,171,'3008','ด่านขุนทด','Dan Khun Thot',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(206,171,'3009','โนนไทย','Non Thai',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(207,171,'3010','โนนสูง','Non Sung',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(208,171,'3011','ขามสะแกแสง','Kham Sakaesaeng',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(209,171,'3012','บัวใหญ่','Bua Yai',12,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(210,171,'3013','ประทาย','Prathai',13,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(211,171,'3014','ปักธงชัย','Pak Thong Chai',14,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(212,171,'3015','พิมาย','Phimai',15,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(213,171,'3016','ห้วยแถลง','Huai Thalaeng',16,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(214,171,'3017','ชุมพวง','Chum Phuang',17,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(215,171,'3018','สูงเนิน','Sung Noen',18,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(216,171,'3019','ขามทะเลสอ','Kham Thale So',19,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(217,171,'3020','สีคิ้ว','Sikhio',20,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(218,171,'3021','ปากช่อง','Pak Chong',21,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(219,171,'3022','หนองบุญมาก','Nong Bunmak',22,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(220,171,'3023','แก้งสนามนาง','Kaeng Sanam Nang',23,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(221,171,'3024','โนนแดง','Non Daeng',24,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(222,171,'3025','วังน้ำเขียว','Wang Nam Khiao',25,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(223,171,'3026','เทพารักษ์','Thepharak',26,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(224,171,'3027','เมืองยาง','Mueang Yang',27,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(225,171,'3028','พระทองคำ','Phra Thong Kham',28,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(226,171,'3029','ลำทะเมนชัย','Lam Thamenchai',29,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(227,171,'3030','บัวลาย','Bua Lai',30,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(228,171,'3031','สีดา','Sida',31,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(229,171,'3032','เฉลิมพระเกียรติ','Chaloem Phra Kiat',32,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(230,172,'3101','เมืองบุรีรัมย์','Mueang Buri Ram',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(231,172,'3102','คูเมือง','Khu Mueang',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(232,172,'3103','กระสัง','Krasang',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(233,172,'3104','นางรอง','Nang Rong',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(234,172,'3105','หนองกี่','Nong Ki',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(235,172,'3106','ละหานทราย','Lahan Sai',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(236,172,'3107','ประโคนชัย','Prakhon Chai',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(237,172,'3108','บ้านกรวด','Ban Kruat',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(238,172,'3109','พุทไธสง','Phutthaisong',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(239,172,'3110','ลำปลายมาศ','Lam Plai Mat',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(240,172,'3111','สตึก','Satuek',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(241,172,'3112','ปะคำ','Pakham',12,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(242,172,'3113','นาโพธิ์','Na Pho',13,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(243,172,'3114','หนองหงส์','Nong Hong',14,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(244,172,'3115','พลับพลาชัย','Phlapphla Chai',15,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(245,172,'3116','ห้วยราช','Huai Rat',16,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(246,172,'3117','โนนสุวรรณ','Non Suwan',17,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(247,172,'3118','ชำนิ','Chamni',18,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(248,172,'3119','บ้านใหม่ไชยพจน์','Ban Mai Chaiyaphot',19,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(249,172,'3120','โนนดินแดง','Non Din Daeng',20,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(250,172,'3121','บ้านด่าน','Ban Dan',21,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(251,172,'3122','แคนดง','Khaen Dong',22,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(252,172,'3123','เฉลิมพระเกียรติ','Chaloem Phra Kiat',23,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(253,173,'3201','เมืองสุรินทร์','Mueang Surin',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(254,173,'3202','ชุมพลบุรี','Chumphon Buri',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(255,173,'3203','ท่าตูม','Tha Tum',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(256,173,'3204','จอมพระ','Chom Phra',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(257,173,'3205','ปราสาท','Prasat',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(258,173,'3206','กาบเชิง','Kap Choeng',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(259,173,'3207','รัตนบุรี','Rattanaburi',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(260,173,'3208','สนม','Sanom',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(261,173,'3209','ศีขรภูมิ','Sikhoraphum',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(262,173,'3210','สังขะ','Sangkha',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(263,173,'3211','ลำดวน','Lamduan',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(264,173,'3212','สำโรงทาบ','Samrong Thap',12,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(265,173,'3213','บัวเชด','Buachet',13,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(266,173,'3214','พนมดงรัก','Phanom Dong Rak',14,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(267,173,'3215','ศรีณรงค์','Si Narong',15,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(268,173,'3216','เขวาสินรินทร์','Khwao Sinrin',16,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(269,173,'3217','โนนนารายณ์','Non Narai',17,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(270,174,'3301','เมืองศรีสะเกษ','Mueang Si Sa Ket',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(271,174,'3302','ยางชุมน้อย','Yang Chum Noi',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(272,174,'3303','กันทรารมย์','Kanthararom',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(273,174,'3304','กันทรลักษ์','Kantharalak',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(274,174,'3305','ขุขันธ์','Khukhan',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(275,174,'3306','ไพรบึง','Phrai Bueng',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(276,174,'3307','ปรางค์กู่','Prang Ku',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(277,174,'3308','ขุนหาญ','Khun Han',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(278,174,'3309','ราษีไศล','Rasi Salai',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(279,174,'3310','อุทุมพรพิสัย','Uthumphon Phisai',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(280,174,'3311','บึงบูรพ์','Bueng Bun',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(281,174,'3312','ห้วยทับทัน','Huai Thap Than',12,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(282,174,'3313','โนนคูณ','Non Khun',13,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(283,174,'3314','ศรีรัตนะ','Si Rattana',14,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(284,174,'3315','น้ำเกลี้ยง','Nam Kliang',15,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(285,174,'3316','วังหิน','Wang Hin',16,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(286,174,'3317','ภูสิงห์','Phu Sing',17,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(287,174,'3318','เมืองจันทร์','Mueang Chan',18,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(288,174,'3319','เบญจลักษ์','Benchalak',19,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(289,174,'3320','พยุห์','Phayu',20,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(290,174,'3321','โพธิ์ศรีสุวรรณ','Pho Si Suwan',21,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(291,174,'3322','ศิลาลาด','Sila Lat',22,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(292,175,'3401','เมืองอุบลราชธานี','Mueang Ubon Ratchathani',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(293,175,'3402','ศรีเมืองใหม่','Si Mueang Mai',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(294,175,'3403','โขงเจียม','Khong Chiam',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(295,175,'3404','เขื่องใน','Khueang Nai',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(296,175,'3405','เขมราฐ','Khemarat',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(297,175,'3407','เดชอุดม','Det Udom',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(298,175,'3408','นาจะหลวย','Na Chaluai',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(299,175,'3409','น้ำยืน','Nam Yuen',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(300,175,'3410','บุณฑริก','Buntharik',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(301,175,'3411','ตระการพืชผล','Trakan Phuet Phon',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(302,175,'3412','กุดข้าวปุ้น','Kut Khaopun',12,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(303,175,'3414','ม่วงสามสิบ','Muang Sam Sip',14,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(304,175,'3415','วารินชำราบ','Warin Chamrap',15,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(305,175,'3419','พิบูลมังสาหาร','Phibun Mangsahan',19,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(306,175,'3420','ตาลสุม','Tan Sum',20,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(307,175,'3421','โพธิ์ไทร','Pho Sai',21,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(308,175,'3422','สำโรง','Samrong',22,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(309,175,'3424','ดอนมดแดง','Don Mot Daeng',24,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(310,175,'3425','สิรินธร','Sirindhorn',25,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(311,175,'3426','ทุ่งศรีอุดม','Thung Si Udom',26,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(312,175,'3429','นาเยีย','Na Yia',29,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(313,175,'3430','นาตาล','Na Tan',30,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(314,175,'3431','เหล่าเสือโก้ก','Lao Suea Kok',31,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(315,175,'3432','สว่างวีระวงศ์','Sawang Wirawong',32,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(316,175,'3433','น้ำขุ่น','Nam Khun',33,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(317,176,'3501','เมืองยโสธร','Mueang Yasothon',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(318,176,'3502','ทรายมูล','Sai Mun',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(319,176,'3503','กุดชุม','Kut Chum',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(320,176,'3504','คำเขื่อนแก้ว','Kham Khuean Kaeo',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(321,176,'3505','ป่าติ้ว','Pa Tio',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(322,176,'3506','มหาชนะชัย','Maha Chana Chai',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(323,176,'3507','ค้อวัง','Kho Wang',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(324,176,'3508','เลิงนกทา','Loeng Nok Tha',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(325,176,'3509','ไทยเจริญ','Thai Charoen',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(326,177,'3601','เมืองชัยภูมิ','Mueang Chaiyaphum',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(327,177,'3602','บ้านเขว้า','Ban Khwao',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(328,177,'3603','คอนสวรรค์','Khon Sawan',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(329,177,'3604','เกษตรสมบูรณ์','Kaset Sombun',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(330,177,'3605','หนองบัวแดง','Nong Bua Daeng',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(331,177,'3606','จัตุรัส','Chatturat',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(332,177,'3607','บำเหน็จณรงค์','Bamnet Narong',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(333,177,'3608','หนองบัวระเหว','Nong Bua Rawe',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(334,177,'3609','เทพสถิต','Thep Sathit',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(335,177,'3610','ภูเขียว','Phu Khiao',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(336,177,'3611','บ้านแท่น','Ban Thaen',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(337,177,'3612','แก้งคร้อ','Kaeng Khro',12,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(338,177,'3613','คอนสาร','Khon San',13,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(339,177,'3614','ภักดีชุมพล','Phakdi Chumphon',14,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(340,177,'3615','เนินสง่า','Noen Sa-nga',15,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(341,177,'3616','ซับใหญ่','Sap Yai',16,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(342,178,'3701','เมืองอำนาจเจริญ','Mueang Amnat Charoen',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(343,178,'3702','ชานุมาน','Chanuman',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(344,178,'3703','ปทุมราชวงศา','Pathum Ratchawongsa',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(345,178,'3704','พนา','Phana',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(346,178,'3705','เสนางคนิคม','Senangkhanikhom',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(347,178,'3706','หัวตะพาน','Hua Taphan',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(348,178,'3707','ลืออำนาจ','Lue Amnat',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(349,179,'3801','เมืองบึงกาฬ','Mueang Bueng Kan',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(350,179,'3802','พรเจริญ','Phon Charoen',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(351,179,'3803','โซ่พิสัย','So Phisai',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(352,179,'3804','เซกา','Seka',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(353,179,'3805','ปากคาด','Pak Khat',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(354,179,'3806','บึงโขงหลง','Bueng Khong Long',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(355,179,'3807','ศรีวิไล','Si Wilai',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(356,179,'3808','บุ่งคล้า','Bung Khla',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(357,180,'3901','เมืองหนองบัวลำภู','Mueang Nong Bua Lam Phu',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(358,180,'3902','นากลาง','Na Klang',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(359,180,'3903','โนนสัง','Non Sang',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(360,180,'3904','ศรีบุญเรือง','Si Bun Rueang',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(361,180,'3905','สุวรรณคูหา','Suwannakhuha',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(362,180,'3906','นาวัง','Na Wang',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(363,181,'4001','เมืองขอนแก่น','Mueang Khon Kaen',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(364,181,'4002','บ้านฝาง','Ban Fang',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(365,181,'4003','พระยืน','Phra Yuen',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(366,181,'4004','หนองเรือ','Nong Ruea',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(367,181,'4005','ชุมแพ','Chum Phae',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(368,181,'4006','สีชมพู','Si Chomphu',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(369,181,'4007','น้ำพอง','Nam Phong',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(370,181,'4008','อุบลรัตน์','Ubolratana',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(371,181,'4009','กระนวน','Kranuan',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(372,181,'4010','บ้านไผ่','Ban Phai',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(373,181,'4011','เปือยน้อย','Pueai Noi',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(374,181,'4012','พล','Phon',12,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(375,181,'4013','แวงใหญ่','Waeng Yai',13,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(376,181,'4014','แวงน้อย','Waeng Noi',14,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(377,181,'4015','หนองสองห้อง','Nong Song Hong',15,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(378,181,'4016','ภูเวียง','Phu Wiang',16,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(379,181,'4017','มัญจาคีรี','Mancha Khiri',17,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(380,181,'4018','ชนบท','Chonnabot',18,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(381,181,'4019','เขาสวนกวาง','Khao Suan Kwang',19,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(382,181,'4020','ภูผาม่าน','Phu Pha Man',20,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(383,181,'4021','ซำสูง','Sam Sung',21,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(384,181,'4022','โคกโพธิ์ไชย','Khok Pho Chai',22,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(385,181,'4023','หนองนาคำ','Nong Na Kham',23,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(386,181,'4024','บ้านแฮด','Ban Haet',24,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(387,181,'4025','โนนศิลา','Non Sila',25,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(388,181,'4029','เวียงเก่า','Wiang Kao',29,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(389,182,'4101','เมืองอุดรธานี','Mueang Udon Thani',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(390,182,'4102','กุดจับ','Kut Chap',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(391,182,'4103','หนองวัวซอ','Nong Wua So',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(392,182,'4104','กุมภวาปี','Kumphawapi',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(393,182,'4105','โนนสะอาด','Non Sa-at',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(394,182,'4106','หนองหาน','Nong Han',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(395,182,'4107','ทุ่งฝน','Thung Fon',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(396,182,'4108','ไชยวาน','Chai Wan',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(397,182,'4109','ศรีธาตุ','Si That',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(398,182,'4110','วังสามหมอ','Wang Sam Mo',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(399,182,'4111','บ้านดุง','Ban Dung',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(400,182,'4117','บ้านผือ','Ban Phue',17,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(401,182,'4118','น้ำโสม','Nam Som',18,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(402,182,'4119','เพ็ญ','Phen',19,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(403,182,'4120','สร้างคอม','Sang Khom',20,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(404,182,'4121','หนองแสง','Nong Saeng',21,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(405,182,'4122','นายูง','Na Yung',22,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(406,182,'4123','พิบูลย์รักษ์','Phibun Rak',23,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(407,182,'4124','กู่แก้ว','Ku Kaeo',24,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(408,182,'4125','ประจักษ์ศิลปาคม','Prachak Sinlapakhom',25,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(409,183,'4201','เมืองเลย','Mueang Loei',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(410,183,'4202','นาด้วง','Na Duang',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(411,183,'4203','เชียงคาน','Chiang Khan',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(412,183,'4204','ปากชม','Pak Chom',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(413,183,'4205','ด่านซ้าย','Dan Sai',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(414,183,'4206','นาแห้ว','Na Haeo',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(415,183,'4207','ภูเรือ','Phu Ruea',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(416,183,'4208','ท่าลี่','Tha Li',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(417,183,'4209','วังสะพุง','Wang Saphung',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(418,183,'4210','ภูกระดึง','Phu Kradueng',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(419,183,'4211','ภูหลวง','Phu Luang',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(420,183,'4212','ผาขาว','Pha Khao',12,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(421,183,'4213','เอราวัณ','Erawan',13,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(422,183,'4214','หนองหิน','Nong Hin',14,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(423,184,'4301','เมืองหนองคาย','Mueang Nong Khai',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(424,184,'4302','ท่าบ่อ','Tha Bo',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(425,184,'4305','โพนพิสัย','Phon Phisai',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(426,184,'4307','ศรีเชียงใหม่','Si Chiang Mai',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(427,184,'4308','สังคม','Sangkhom',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(428,184,'4314','สระใคร','Sakhrai',14,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(429,184,'4315','เฝ้าไร่','Fao Rai',15,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(430,184,'4316','รัตนวาปี','Rattanawapi',16,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(431,184,'4317','โพธิ์ตาก','Pho Tak',17,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(432,185,'4401','เมืองมหาสารคาม','Mueang Maha Sarakham',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(433,185,'4402','แกดำ','Kae Dam',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(434,185,'4403','โกสุมพิสัย','Kosum Phisai',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(435,185,'4404','กันทรวิชัย','Kantharawichai',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(436,185,'4405','เชียงยืน','Chiang Yuen',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(437,185,'4406','บรบือ','Borabue',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(438,185,'4407','นาเชือก','Na Chueak',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(439,185,'4408','พยัคฆภูมิพิสัย','Phayakkhaphum Phisai',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(440,185,'4409','วาปีปทุม','Wapi Pathum',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(441,185,'4410','นาดูน','Na Dun',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(442,185,'4411','ยางสีสุราช','Yang Si Surat',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(443,185,'4412','กุดรัง','Kut Rang',12,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(444,185,'4413','ชื่นชม','Chuen Chom',13,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(445,186,'4501','เมืองร้อยเอ็ด','Mueang Roi Et',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(446,186,'4502','เกษตรวิสัย','Kaset Wisai',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(447,186,'4503','ปทุมรัตต์','Pathum Rat',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(448,186,'4504','จตุรพักตรพิมาน','Chaturaphak Phiman',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(449,186,'4505','ธวัชบุรี','Thawat Buri',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(450,186,'4506','พนมไพร','Phanom Phrai',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(451,186,'4507','โพนทอง','Phon Thong',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(452,186,'4508','โพธิ์ชัย','Pho Chai',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(453,186,'4509','หนองพอก','Nong Phok',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(454,186,'4510','เสลภูมิ','Selaphum',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(455,186,'4511','สุวรรณภูมิ','Suwannaphum',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(456,186,'4512','เมืองสรวง','Mueang Suang',12,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(457,186,'4513','โพนทราย','Phon Sai',13,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(458,186,'4514','อาจสามารถ','At Samat',14,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(459,186,'4515','เมยวดี','Moei Wadi',15,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(460,186,'4516','ศรีสมเด็จ','Si Somdet',16,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(461,186,'4517','จังหาร','Changhan',17,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(462,186,'4518','เชียงขวัญ','Chiang Khwan',18,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(463,186,'4519','หนองฮี','Nong Hi',19,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(464,186,'4520','ทุ่งเขาหลวง','Thung Khao Luang',20,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(465,187,'4601','เมืองกาฬสินธุ์','Mueang Kalasin',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(466,187,'4602','นามน','Na Mon',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(467,187,'4603','กมลาไสย','Kamalasai',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(468,187,'4604','ร่องคำ','Rong Kham',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(469,187,'4605','กุฉินารายณ์','Kuchinarai',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(470,187,'4606','เขาวง','Khao Wong',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(471,187,'4607','ยางตลาด','Yang Talat',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(472,187,'4608','ห้วยเม็ก','Huai Mek',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(473,187,'4609','สหัสขันธ์','Sahatsakhan',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(474,187,'4610','คำม่วง','Kham Muang',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(475,187,'4611','ท่าคันโท','Tha Khantho',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(476,187,'4612','หนองกุงศรี','Nong Kung Si',12,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(477,187,'4613','สมเด็จ','Somdet',13,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(478,187,'4614','ห้วยผึ้ง','Huai Phueng',14,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(479,187,'4615','สามชัย','Sam Chai',15,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(480,187,'4616','นาคู','Na Khu',16,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(481,187,'4617','ดอนจาน','Don Chan',17,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(482,187,'4618','ฆ้องชัย','Khong Chai',18,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(483,188,'4701','เมืองสกลนคร','Mueang Sakon Nakhon',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(484,188,'4702','กุสุมาลย์','Kusuman',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(485,188,'4703','กุดบาก','Kut Bak',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(486,188,'4704','พรรณานิคม','Phanna Nikhom',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(487,188,'4705','พังโคน','Phang Khon',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(488,188,'4706','วาริชภูมิ','Waritchaphum',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(489,188,'4707','นิคมน้ำอูน','Nikhom Nam Un',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(490,188,'4708','วานรนิวาส','Wanon Niwat',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(491,188,'4709','คำตากล้า','Kham Ta Kla',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(492,188,'4710','บ้านม่วง','Ban Muang',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(493,188,'4711','อากาศอำนวย','Akat Amnuai',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(494,188,'4712','สว่างแดนดิน','Sawang Daen Din',12,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(495,188,'4713','ส่องดาว','Song Dao',13,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(496,188,'4714','เต่างอย','Tao Ngoi',14,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(497,188,'4715','โคกศรีสุพรรณ','Khok Si Suphan',15,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(498,188,'4716','เจริญศิลป์','Charoen Sin',16,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(499,188,'4717','โพนนาแก้ว','Phon Na Kaeo',17,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(500,188,'4718','ภูพาน','Phu Phan',18,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(501,189,'4801','เมืองนครพนม','Mueang Nakhon Phanom',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(502,189,'4802','ปลาปาก','Pla Pak',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(503,189,'4803','ท่าอุเทน','Tha Uthen',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(504,189,'4804','บ้านแพง','Ban Phaeng',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(505,189,'4805','ธาตุพนม','That Phanom',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(506,189,'4806','เรณูนคร','Renu Nakhon',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(507,189,'4807','นาแก','Na Kae',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(508,189,'4808','ศรีสงคราม','Si Songkhram',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(509,189,'4809','นาหว้า','Na Wa',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(510,189,'4810','โพนสวรรค์','Phon Sawan',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(511,189,'4811','นาทม','Na Thom',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(512,189,'4812','วังยาง','Wang Yang',12,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(513,190,'4901','เมืองมุกดาหาร','Mueang Mukdahan',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(514,190,'4902','นิคมคำสร้อย','Nikhom Kham Soi',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(515,190,'4903','ดอนตาล','Don Tan',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(516,190,'4904','ดงหลวง','Dong Luang',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(517,190,'4905','คำชะอี','Khamcha-i',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(518,190,'4906','หว้านใหญ่','Wan Yai',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(519,190,'4907','หนองสูง','Nong Sung',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(520,191,'5001','เมืองเชียงใหม่','Mueang Chiang Mai',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(521,191,'5002','จอมทอง','Chom Thong',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(522,191,'5003','แม่แจ่ม','Mae Chaem',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(523,191,'5004','เชียงดาว','Chiang Dao',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(524,191,'5005','ดอยสะเก็ด','Doi Saket',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(525,191,'5006','แม่แตง','Mae Taeng',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(526,191,'5007','แม่ริม','Mae Rim',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(527,191,'5008','สะเมิง','Samoeng',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(528,191,'5009','ฝาง','Fang',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(529,191,'5010','แม่อาย','Mae Ai',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(530,191,'5011','พร้าว','Phrao',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(531,191,'5012','สันป่าตอง','San Pa Tong',12,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(532,191,'5013','สันกำแพง','San Kamphaeng',13,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(533,191,'5014','สันทราย','San Sai',14,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(534,191,'5015','หางดง','Hang Dong',15,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(535,191,'5016','ฮอด','Hot',16,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(536,191,'5017','ดอยเต่า','Doi Tao',17,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(537,191,'5018','อมก๋อย','Omkoi',18,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(538,191,'5019','สารภี','Saraphi',19,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(539,191,'5020','เวียงแหง','Wiang Haeng',20,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(540,191,'5021','ไชยปราการ','Chai Prakan',21,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(541,191,'5022','แม่วาง','Mae Wang',22,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(542,191,'5023','แม่ออน','Mae On',23,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(543,191,'5024','ดอยหล่อ','Doi Lo',24,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(544,191,'5025','กัลยาณิวัฒนา','Galayani Vadhana',25,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(545,192,'5101','เมืองลำพูน','Mueang Lamphun',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(546,192,'5102','แม่ทา','Mae Tha',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(547,192,'5103','บ้านโฮ่ง','Ban Hong',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(548,192,'5104','ลี้','Li',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(549,192,'5105','ทุ่งหัวช้าง','Thung Hua Chang',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(550,192,'5106','ป่าซาง','Pa Sang',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(551,192,'5107','บ้านธิ','Ban Thi',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(552,192,'5108','เวียงหนองล่อง','Wiang Nong Long',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(553,193,'5201','เมืองลำปาง','Mueang Lampang',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(554,193,'5202','แม่เมาะ','Mae Mo',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(555,193,'5203','เกาะคา','Ko Kha',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(556,193,'5204','เสริมงาม','Soem Ngam',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(557,193,'5205','งาว','Ngao',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(558,193,'5206','แจ้ห่ม','Chae Hom',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(559,193,'5207','วังเหนือ','Wang Nuea',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(560,193,'5208','เถิน','Thoen',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(561,193,'5209','แม่พริก','Mae Phrik',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(562,193,'5210','แม่ทะ','Mae Tha',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(563,193,'5211','สบปราบ','Sop Prap',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(564,193,'5212','ห้างฉัตร','Hang Chat',12,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(565,193,'5213','เมืองปาน','Mueang Pan',13,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(566,194,'5301','เมืองอุตรดิตถ์','Mueang Uttaradit',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(567,194,'5302','ตรอน','Tron',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(568,194,'5303','ท่าปลา','Tha Pla',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(569,194,'5304','น้ำปาด','Nam Pat',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(570,194,'5305','ฟากท่า','Fak Tha',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(571,194,'5306','บ้านโคก','Ban Khok',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(572,194,'5307','พิชัย','Phichai',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(573,194,'5308','ลับแล','Laplae',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(574,194,'5309','ทองแสนขัน','Thong Saen Khan',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(575,195,'5401','เมืองแพร่','Mueang Phrae',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(576,195,'5402','ร้องกวาง','Rong Kwang',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(577,195,'5403','ลอง','Long',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(578,195,'5404','สูงเม่น','Sung Men',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(579,195,'5405','เด่นชัย','Den Chai',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(580,195,'5406','สอง','Song',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(581,195,'5407','วังชิ้น','Wang Chin',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(582,195,'5408','หนองม่วงไข่','Nong Muang Khai',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(583,196,'5501','เมืองน่าน','Mueang Nan',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(584,196,'5502','แม่จริม','Mae Charim',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(585,196,'5503','บ้านหลวง','Ban Luang',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(586,196,'5504','นาน้อย','Na Noi',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(587,196,'5505','ปัว','Pua',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(588,196,'5506','ท่าวังผา','Tha Wang Pha',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(589,196,'5507','เวียงสา','Wiang Sa',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(590,196,'5508','ทุ่งช้าง','Thung Chang',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(591,196,'5509','เชียงกลาง','Chiang Klang',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(592,196,'5510','นาหมื่น','Na Muen',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(593,196,'5511','สันติสุข','Santi Suk',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(594,196,'5512','บ่อเกลือ','Bo Kluea',12,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(595,196,'5513','สองแคว','Song Khwae',13,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(596,196,'5514','ภูเพียง','Phu Phiang',14,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(597,196,'5515','เฉลิมพระเกียรติ','Chaloem Phra Kiat',15,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(598,197,'5601','เมืองพะเยา','Mueang Phayao',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(599,197,'5602','จุน','Chun',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(600,197,'5603','เชียงคำ','Chiang Kham',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(601,197,'5604','เชียงม่วน','Chiang Muan',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(602,197,'5605','ดอกคำใต้','Dok Khamtai',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(603,197,'5606','ปง','Pong',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(604,197,'5607','แม่ใจ','Mae Chai',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(605,197,'5608','ภูซาง','Phu Sang',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(606,197,'5609','ภูกามยาว','Phu Kamyao',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(607,198,'5701','เมืองเชียงราย','Mueang Chiang Rai',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(608,198,'5702','เวียงชัย','Wiang Chai',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(609,198,'5703','เชียงของ','Chiang Khong',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(610,198,'5704','เทิง','Thoeng',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(611,198,'5705','พาน','Phan',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(612,198,'5706','ป่าแดด','Pa Daet',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(613,198,'5707','แม่จัน','Mae Chan',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(614,198,'5708','เชียงแสน','Chiang Saen',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(615,198,'5709','แม่สาย','Mae Sai',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(616,198,'5710','แม่สรวย','Mae Suai',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(617,198,'5711','เวียงป่าเป้า','Wiang Pa Pao',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(618,198,'5712','พญาเม็งราย','Phaya Mengrai',12,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(619,198,'5713','เวียงแก่น','Wiang Kaen',13,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(620,198,'5714','ขุนตาล','Khun Tan',14,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(621,198,'5715','แม่ฟ้าหลวง','Mae Fa Luang',15,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(622,198,'5716','แม่ลาว','Mae Lao',16,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(623,198,'5717','เวียงเชียงรุ้ง','Wiang Chiang Rung',17,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(624,198,'5718','ดอยหลวง','Doi Luang',18,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(625,199,'5801','เมืองแม่ฮ่องสอน','Mueang Mae Hong Son',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(626,199,'5802','ขุนยวม','Khun Yuam',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(627,199,'5803','ปาย','Pai',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(628,199,'5804','แม่สะเรียง','Mae Sariang',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(629,199,'5805','แม่ลาน้อย','Mae La Noi',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(630,199,'5806','สบเมย','Sop Moei',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(631,199,'5807','ปางมะผ้า','Pang Mapha',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(632,200,'6001','เมืองนครสวรรค์','Mueang Nakhon Sawan',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(633,200,'6002','โกรกพระ','Krok Phra',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(634,200,'6003','ชุมแสง','Chum Saeng',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(635,200,'6004','หนองบัว','Nong Bua',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(636,200,'6005','บรรพตพิสัย','Banphot Phisai',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(637,200,'6006','เก้าเลี้ยว','Kao Liao',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(638,200,'6007','ตาคลี','Takhli',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(639,200,'6008','ท่าตะโก','Tha Tako',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(640,200,'6009','ไพศาลี','Phaisali',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(641,200,'6010','พยุหะคีรี','Phayuha Khiri',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(642,200,'6011','ลาดยาว','Lat Yao',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(643,200,'6012','ตากฟ้า','Tak Fa',12,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(644,200,'6013','แม่วงก์','Mae Wong',13,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(645,200,'6014','แม่เปิน','Mae Poen',14,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(646,200,'6015','ชุมตาบง','Chum Ta Bong',15,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(647,201,'6101','เมืองอุทัยธานี','Mueang Uthai Thani',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(648,201,'6102','ทัพทัน','Thap Than',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(649,201,'6103','สว่างอารมณ์','Sawang Arom',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(650,201,'6104','หนองฉาง','Nong Chang',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(651,201,'6105','หนองขาหย่าง','Nong Khayang',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(652,201,'6106','บ้านไร่','Ban Rai',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(653,201,'6107','ลานสัก','Lan Sak',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(654,201,'6108','ห้วยคต','Huai Khot',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(655,202,'6201','เมืองกำแพงเพชร','Mueang Kamphaeng Phet',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(656,202,'6202','ไทรงาม','Sai Ngam',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(657,202,'6203','คลองลาน','Khlong Lan',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(658,202,'6204','ขาณุวรลักษบุรี','Khanu Woralaksaburi',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(659,202,'6205','คลองขลุง','Khlong Khlung',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(660,202,'6206','พรานกระต่าย','Phran Kratai',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(661,202,'6207','ลานกระบือ','Lan Krabue',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(662,202,'6208','ทรายทองวัฒนา','Sai Thong Watthana',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(663,202,'6209','ปางศิลาทอง','Pang Sila Thong',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(664,202,'6210','บึงสามัคคี','Bueng Samakkhi',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(665,202,'6211','โกสัมพีนคร','Kosamphi Nakhon',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(666,203,'6301','เมืองตาก','Mueang Tak',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(667,203,'6302','บ้านตาก','Ban Tak',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(668,203,'6303','สามเงา','Sam Ngao',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(669,203,'6304','แม่ระมาด','Mae Ramat',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(670,203,'6305','ท่าสองยาง','Tha Song Yang',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(671,203,'6306','แม่สอด','Mae Sot',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(672,203,'6307','พบพระ','Phop Phra',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(673,203,'6308','อุ้มผาง','Umphang',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(674,203,'6309','วังเจ้า','Wang Chao',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(675,204,'6401','เมืองสุโขทัย','Mueang Sukhothai',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(676,204,'6402','บ้านด่านลานหอย','Ban Dan Lan Hoi',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(677,204,'6403','คีรีมาศ','Khiri Mat',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(678,204,'6404','กงไกรลาศ','Kong Krailat',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(679,204,'6405','ศรีสัชนาลัย','Si Satchanalai',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(680,204,'6406','ศรีสำโรง','Si Samrong',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(681,204,'6407','สวรรคโลก','Sawankhalok',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(682,204,'6408','ศรีนคร','Si Nakhon',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(683,204,'6409','ทุ่งเสลี่ยม','Thung Saliam',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(684,205,'6501','เมืองพิษณุโลก','Mueang Phitsanulok',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(685,205,'6502','นครไทย','Nakhon Thai',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(686,205,'6503','ชาติตระการ','Chat Trakan',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(687,205,'6504','บางระกำ','Bang Rakam',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(688,205,'6505','บางกระทุ่ม','Bang Krathum',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(689,205,'6506','พรหมพิราม','Phrom Phiram',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(690,205,'6507','วัดโบสถ์','Wat Bot',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(691,205,'6508','วังทอง','Wang Thong',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(692,205,'6509','เนินมะปราง','Noen Maprang',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(693,206,'6601','เมืองพิจิตร','Mueang Phichit',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(694,206,'6602','วังทรายพูน','Wang Sai Phun',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(695,206,'6603','โพธิ์ประทับช้าง','Pho Prathap Chang',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(696,206,'6604','ตะพานหิน','Taphan Hin',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(697,206,'6605','บางมูลนาก','Bang Mun Nak',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(698,206,'6606','โพทะเล','Pho Thale',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(699,206,'6607','สามง่าม','Sam Ngam',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(700,206,'6608','ทับคล้อ','Thap Khlo',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(701,206,'6609','สากเหล็ก','Sak Lek',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(702,206,'6610','บึงนาราง','Bueng Na Rang',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(703,206,'6611','ดงเจริญ','Dong Charoen',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(704,206,'6612','วชิรบารมี','Wachirabarami',12,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(705,207,'6701','เมืองเพชรบูรณ์','Mueang Phetchabun',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(706,207,'6702','ชนแดน','Chon Daen',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(707,207,'6703','หล่มสัก','Lom Sak',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(708,207,'6704','หล่มเก่า','Lom Kao',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(709,207,'6705','วิเชียรบุรี','Wichian Buri',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(710,207,'6706','ศรีเทพ','Si Thep',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(711,207,'6707','หนองไผ่','Nong Phai',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(712,207,'6708','บึงสามพัน','Bueng Sam Phan',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(713,207,'6709','น้ำหนาว','Nam Nao',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(714,207,'6710','วังโป่ง','Wang Pong',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(715,207,'6711','เขาค้อ','Khao Kho',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(716,208,'7001','เมืองราชบุรี','Mueang Ratchaburi',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(717,208,'7002','จอมบึง','Chom Bueng',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(718,208,'7003','สวนผึ้ง','Suan Phueng',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(719,208,'7004','ดำเนินสะดวก','Damnoen Saduak',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(720,208,'7005','บ้านโป่ง','Ban Pong',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(721,208,'7006','บางแพ','Bang Phae',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(722,208,'7007','โพธาราม','Photharam',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(723,208,'7008','ปากท่อ','Pak Tho',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(724,208,'7009','วัดเพลง','Wat Phleng',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(725,208,'7010','บ้านคา','Ban Kha',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(726,209,'7101','เมืองกาญจนบุรี','Mueang Kanchanaburi',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(727,209,'7102','ไทรโยค','Sai Yok',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(728,209,'7103','บ่อพลอย','Bo Phloi',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(729,209,'7104','ศรีสวัสดิ์','Si Sawat',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(730,209,'7105','ท่ามะกา','Tha Maka',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(731,209,'7106','ท่าม่วง','Tha Muang',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(732,209,'7107','ทองผาภูมิ','Thong Pha Phum',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(733,209,'7108','สังขละบุรี','Sangkhla Buri',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(734,209,'7109','พนมทวน','Phanom Thuan',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(735,209,'7110','เลาขวัญ','Lao Khwan',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(736,209,'7111','ด่านมะขามเตี้ย','Dan Makham Tia',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(737,209,'7112','หนองปรือ','Nong Prue',12,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(738,209,'7113','ห้วยกระเจา','Huai Krachao',13,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(739,210,'7201','เมืองสุพรรณบุรี','Mueang Suphan Buri',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(740,210,'7202','เดิมบางนางบวช','Doem Bang Nang Buat',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(741,210,'7203','ด่านช้าง','Dan Chang',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(742,210,'7204','บางปลาม้า','Bang Pla Ma',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(743,210,'7205','ศรีประจันต์','Si Prachan',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(744,210,'7206','ดอนเจดีย์','Don Chedi',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(745,210,'7207','สองพี่น้อง','Song Phi Nong',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(746,210,'7208','สามชุก','Sam Chuk',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(747,210,'7209','อู่ทอง','U Thong',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(748,210,'7210','หนองหญ้าไซ','Nong Ya Sai',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(749,211,'7301','เมืองนครปฐม','Mueang Nakhon Pathom',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(750,211,'7302','กำแพงแสน','Kamphaeng Saen',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(751,211,'7303','นครชัยศรี','Nakhon Chai Si',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(752,211,'7304','ดอนตูม','Don Tum',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(753,211,'7305','บางเลน','Bang Len',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(754,211,'7306','สามพราน','Sam Phran',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(755,211,'7307','พุทธมณฑล','Phutthamonthon',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(756,212,'7401','เมืองสมุทรสาคร','Mueang Samut Sakhon',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(757,212,'7402','กระทุ่มแบน','Krathum Baen',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(758,212,'7403','บ้านแพ้ว','Ban Phaeo',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(759,213,'7501','เมืองสมุทรสงคราม','Mueang Samut Songkhram',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(760,213,'7502','บางคนที','Bang Khonthi',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(761,213,'7503','อัมพวา','Amphawa',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(762,214,'7601','เมืองเพชรบุรี','Mueang Phetchaburi',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(763,214,'7602','เขาย้อย','Khao Yoi',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(764,214,'7603','หนองหญ้าปล้อง','Nong Ya Plong',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(765,214,'7604','ชะอำ','Cha-am',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(766,214,'7605','ท่ายาง','Tha Yang',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(767,214,'7606','บ้านลาด','Ban Lat',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(768,214,'7607','บ้านแหลม','Ban Laem',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(769,214,'7608','แก่งกระจาน','Kaeng Krachan',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(770,215,'7701','เมืองประจวบคีรีขันธ์','Mueang Prachuap Khiri Khan',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(771,215,'7702','กุยบุรี','Kui Buri',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(772,215,'7703','ทับสะแก','Thap Sakae',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(773,215,'7704','บางสะพาน','Bang Saphan',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(774,215,'7705','บางสะพานน้อย','Bang Saphan Noi',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(775,215,'7706','ปราณบุรี','Pran Buri',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(776,215,'7707','หัวหิน','Hua Hin',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(777,215,'7708','สามร้อยยอด','Sam Roi Yot',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(778,216,'8001','เมืองนครศรีธรรมราช','Mueang Nakhon Si Thammarat',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(779,216,'8002','พรหมคีรี','Phrom Khiri',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(780,216,'8003','ลานสกา','Lan Saka',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(781,216,'8004','ฉวาง','Chawang',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(782,216,'8005','พิปูน','Phipun',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(783,216,'8006','เชียรใหญ่','Chian Yai',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(784,216,'8007','ชะอวด','Cha-uat',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(785,216,'8008','ท่าศาลา','Tha Sala',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(786,216,'8009','ทุ่งสง','Thung Song',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(787,216,'8010','นาบอน','Na Bon',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(788,216,'8011','ทุ่งใหญ่','Thung Yai',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(789,216,'8012','ปากพนัง','Pak Phanang',12,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(790,216,'8013','ร่อนพิบูลย์','Ron Phibun',13,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(791,216,'8014','สิชล','Sichon',14,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(792,216,'8015','ขนอม','Khanom',15,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(793,216,'8016','หัวไทร','Hua Sai',16,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(794,216,'8017','บางขัน','Bang Khan',17,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(795,216,'8018','ถ้ำพรรณรา','Tham Phannara',18,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(796,216,'8019','จุฬาภรณ์','Chulabhorn',19,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(797,216,'8020','พระพรหม','Phra Phrom',20,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(798,216,'8021','นบพิตำ','Nopphitam',21,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(799,216,'8022','ช้างกลาง','Chang Klang',22,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(800,216,'8023','เฉลิมพระเกียรติ','Chaloem Phra Kiat',23,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(801,217,'8101','เมืองกระบี่','Mueang Krabi',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(802,217,'8102','เขาพนม','Khao Phanom',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(803,217,'8103','เกาะลันตา','Ko Lanta',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(804,217,'8104','คลองท่อม','Khlong Thom',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(805,217,'8105','อ่าวลึก','Ao Luek',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(806,217,'8106','ปลายพระยา','Plai Phraya',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(807,217,'8107','ลำทับ','Lam Thap',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(808,217,'8108','เหนือคลอง','Nuea Khlong',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(809,218,'8201','เมืองพังงา','Mueang Phang-nga',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(810,218,'8202','เกาะยาว','Ko Yao',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(811,218,'8203','กะปง','Kapong',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(812,218,'8204','ตะกั่วทุ่ง','Takua Thung',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(813,218,'8205','ตะกั่วป่า','Takua Pa',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(814,218,'8206','คุระบุรี','Khura Buri',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(815,218,'8207','ทับปุด','Thap Put',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(816,218,'8208','ท้ายเหมือง','Thai Mueang',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(817,219,'8301','เมืองภูเก็ต','Mueang Phuket',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(818,219,'8302','กะทู้','Kathu',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(819,219,'8303','ถลาง','Thalang',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(820,220,'8401','เมืองสุราษฎร์ธานี','Mueang Surat Thani',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(821,220,'8402','กาญจนดิษฐ์','Kanchanadit',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(822,220,'8403','ดอนสัก','Don Sak',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(823,220,'8404','เกาะสมุย','Ko Samui',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(824,220,'8405','เกาะพะงัน','Ko Pha-ngan',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(825,220,'8406','ไชยา','Chaiya',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(826,220,'8407','ท่าชนะ','Tha Chana',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(827,220,'8408','คีรีรัฐนิคม','Khiri Rat Nikhom',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(828,220,'8409','บ้านตาขุน','Ban Ta Khun',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(829,220,'8410','พนม','Phanom',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(830,220,'8411','ท่าฉาง','Tha Chang',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(831,220,'8412','บ้านนาสาร','Ban Na San',12,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(832,220,'8413','บ้านนาเดิม','Ban Na Doem',13,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(833,220,'8414','เคียนซา','Khian Sa',14,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(834,220,'8415','เวียงสระ','Wiang Sa',15,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(835,220,'8416','พระแสง','Phrasaeng',16,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(836,220,'8417','พุนพิน','Phunphin',17,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(837,220,'8418','ชัยบุรี','Chai Buri',18,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(838,220,'8419','วิภาวดี','Vibhavadi',19,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(839,221,'8501','เมืองระนอง','Mueang Ranong',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(840,221,'8502','ละอุ่น','La-un',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(841,221,'8503','กะเปอร์','Kapoe',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(842,221,'8504','กระบุรี','Kra Buri',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(843,221,'8505','สุขสำราญ','Suk Samran',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(844,222,'8601','เมืองชุมพร','Mueang Chumphon',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(845,222,'8602','ท่าแซะ','Tha Sae',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(846,222,'8603','ปะทิว','Pathio',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(847,222,'8604','หลังสวน','Lang Suan',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(848,222,'8605','ละแม','Lamae',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(849,222,'8606','พะโต๊ะ','Phato',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(850,222,'8607','สวี','Sawi',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(851,222,'8608','ทุ่งตะโก','Thung Tako',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(852,223,'9001','เมืองสงขลา','Mueang Songkhla',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(853,223,'9002','สทิงพระ','Sathing Phra',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(854,223,'9003','จะนะ','Chana',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(855,223,'9004','นาทวี','Na Thawi',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(856,223,'9005','เทพา','Thepha',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(857,223,'9006','สะบ้าย้อย','Saba Yoi',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(858,223,'9007','ระโนด','Ranot',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(859,223,'9008','กระแสสินธุ์','Krasae Sin',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(860,223,'9009','รัตภูมิ','Rattaphum',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(861,223,'9010','สะเดา','Sadao',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(862,223,'9011','หาดใหญ่','Hat Yai',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(863,223,'9012','นาหม่อม','Na Mom',12,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(864,223,'9013','ควนเนียง','Khuan Niang',13,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(865,223,'9014','บางกล่ำ','Bang Klam',14,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(866,223,'9015','สิงหนคร','Singhanakhon',15,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(867,223,'9016','คลองหอยโข่ง','Khlong Hoi Khong',16,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(868,224,'9101','เมืองสตูล','Mueang Satun',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(869,224,'9102','ควนโดน','Khuan Don',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(870,224,'9103','ควนกาหลง','Khuan Kalong',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(871,224,'9104','ท่าแพ','Tha Phae',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(872,224,'9105','ละงู','La-ngu',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(873,224,'9106','ทุ่งหว้า','Thung Wa',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(874,224,'9107','มะนัง','Manang',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(875,225,'9201','เมืองตรัง','Mueang Trang',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(876,225,'9202','กันตัง','Kantang',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(877,225,'9203','ย่านตาขาว','Yan Ta Khao',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(878,225,'9204','ปะเหลียน','Palian',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(879,225,'9205','สิเกา','Sikao',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(880,225,'9206','ห้วยยอด','Huai Yot',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(881,225,'9207','วังวิเศษ','Wang Wiset',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(882,225,'9208','นาโยง','Na Yong',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(883,225,'9209','รัษฎา','Ratsada',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(884,225,'9210','หาดสำราญ','Hat Samran',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(885,226,'9301','เมืองพัทลุง','Mueang Phatthalung',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(886,226,'9302','กงหรา','Kong Ra',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(887,226,'9303','เขาชัยสน','Khao Chaison',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(888,226,'9304','ตะโหมด','Tamot',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(889,226,'9305','ควนขนุน','Khuan Khanun',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(890,226,'9306','ปากพะยูน','Pak Phayun',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(891,226,'9307','ศรีบรรพต','Si Banphot',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(892,226,'9308','ป่าบอน','Pa Bon',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(893,226,'9309','บางแก้ว','Bang Kaeo',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(894,226,'9310','ป่าพะยอม','Pa Phayom',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(895,226,'9311','ศรีนครินทร์','Srinagarindra',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(896,227,'9401','เมืองปัตตานี','Mueang Pattani',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(897,227,'9402','โคกโพธิ์','Khok Pho',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(898,227,'9403','หนองจิก','Nong Chik',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(899,227,'9404','ปะนาเระ','Panare',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(900,227,'9405','มายอ','Mayo',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(901,227,'9406','ทุ่งยางแดง','Thung Yang Daeng',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(902,227,'9407','สายบุรี','Sai Buri',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(903,227,'9408','ไม้แก่น','Mai Kaen',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(904,227,'9409','ยะหริ่ง','Yaring',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(905,227,'9410','ยะรัง','Yarang',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(906,227,'9411','กะพ้อ','Kapho',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(907,227,'9412','แม่ลาน','Mae Lan',12,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(908,228,'9501','เมืองยะลา','Mueang Yala',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(909,228,'9502','เบตง','Betong',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(910,228,'9503','บันนังสตา','Bannang Sata',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(911,228,'9504','ธารโต','Than To',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(912,228,'9505','ยะหา','Yaha',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(913,228,'9506','รามัน','Raman',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(914,228,'9507','กาบัง','Kabang',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(915,228,'9508','กรงปินัง','Krong Pinang',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(916,229,'9601','เมืองนราธิวาส','Mueang Narathiwat',1,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(917,229,'9602','ตากใบ','Tak Bai',2,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(918,229,'9603','บาเจาะ','Bacho',3,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(919,229,'9604','ยี่งอ','Yi-ngo',4,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(920,229,'9605','ระแงะ','Ra-ngae',5,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(921,229,'9606','รือเสาะ','Rueso',6,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(922,229,'9607','ศรีสาคร','Si Sakhon',7,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(923,229,'9608','แว้ง','Waeng',8,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(924,229,'9609','สุคิริน','Sukhirin',9,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(925,229,'9610','สุไหงโก-ลก','Su-ngai Kolok',10,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(926,229,'9611','สุไหงปาดี','Su-ngai Padi',11,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(927,229,'9612','จะแนะ','Chanae',12,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL),(928,229,'9613','เจาะไอร้อง','Cho-airong',13,1,NULL,'2026-08-09 09:00:53','2026-08-09 09:00:53',NULL,NULL);
/*!40000 ALTER TABLE `districts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `divisions`
--

DROP TABLE IF EXISTS `divisions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `divisions` (
  `id` int NOT NULL AUTO_INCREMENT,
  `code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'รหัสหน่วยงาน',
  `name_th` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'ชื่อหน่วยงาน (ไทย)',
  `name_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'ชื่อหน่วยงาน (อังกฤษ)',
  `short_name` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'ชื่อย่อ',
  `parent_id` int DEFAULT NULL COMMENT 'หน่วยงานแม่ (ถ้ามี)',
  `type` enum('central','regional','provincial') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'central' COMMENT 'ประเภท: ส่วนกลาง/ภูมิภาค/จังหวัด',
  `is_active` tinyint(1) DEFAULT '1',
  `sort_order` int DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_divisions_code` (`code`),
  KEY `idx_divisions_parent` (`parent_id`),
  CONSTRAINT `fk_divisions_parent` FOREIGN KEY (`parent_id`) REFERENCES `divisions` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='หน่วยงาน/กอง/สำนัก';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `divisions`
--

LOCK TABLES `divisions` WRITE;
/*!40000 ALTER TABLE `divisions` DISABLE KEYS */;
/*!40000 ALTER TABLE `divisions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `expense_groups`
--

DROP TABLE IF EXISTS `expense_groups`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `expense_groups` (
  `id` int NOT NULL AUTO_INCREMENT,
  `expense_type_id` int NOT NULL,
  `code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name_th` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `sort_order` int DEFAULT '0',
  `is_active` tinyint(1) DEFAULT '1',
  `deleted_at` timestamp NULL DEFAULT NULL COMMENT 'Soft delete',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` int DEFAULT NULL COMMENT 'ผู้สร้าง',
  `updated_by` int DEFAULT NULL COMMENT 'ผู้แก้ไขล่าสุด',
  PRIMARY KEY (`id`),
  KEY `idx_expense_type` (`expense_type_id`),
  KEY `idx_expense_groups_deleted` (`deleted_at`),
  CONSTRAINT `expense_groups_ibfk_1` FOREIGN KEY (`expense_type_id`) REFERENCES `expense_types` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=14 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='กลุ่มรายจ่าย';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `expense_groups`
--

LOCK TABLES `expense_groups` WRITE;
/*!40000 ALTER TABLE `expense_groups` DISABLE KEYS */;
INSERT INTO `expense_groups` VALUES (1,1,'EG-7bd4','เงินเดือนและค่าจ้างประจำ',NULL,NULL,0,1,NULL,'2026-01-01 07:42:31','2026-01-01 07:42:31',NULL,NULL),(2,1,'EG-0077','ค่าตอบแทนพนักงานราชการ',NULL,NULL,0,1,NULL,'2026-01-01 07:42:31','2026-01-01 07:42:31',NULL,NULL),(3,2,'EG-0c90','ค่าตอบแทนใช้สอยและวัสดุ',NULL,NULL,0,1,NULL,'2026-01-01 07:42:31','2026-01-01 07:42:31',NULL,NULL),(4,2,'EG-8695','ค่าสาธารณูปโภค',NULL,NULL,0,1,NULL,'2026-01-01 07:42:31','2026-01-01 07:42:31',NULL,NULL),(5,3,'EG-42ba','ค่าครุภัณฑ์ ที่ดินและสิ่งก่อสร้าง',NULL,NULL,0,1,NULL,'2026-01-01 07:42:31','2026-01-01 07:42:31',NULL,NULL),(6,4,'EG-1f8f','รายการย่อย ...',NULL,NULL,0,1,NULL,'2026-01-01 07:42:31','2026-01-01 07:42:31',NULL,NULL),(7,5,'EG-1f8f','รายการย่อย ...',NULL,NULL,0,1,NULL,'2026-01-01 07:42:31','2026-01-01 07:42:31',NULL,NULL),(8,4,'EG-b169','ค่าใช้จ่ายในการพัฒนากฎหมาย',NULL,NULL,0,1,NULL,'2026-01-01 07:42:31','2026-01-01 07:42:31',NULL,NULL),(9,4,'EG-4fc9','ค่าใช้จ่ายในการขับเคลื่อนงานยุติธรรมชุมชน',NULL,NULL,0,1,NULL,'2026-01-01 07:42:31','2026-01-01 07:42:31',NULL,NULL),(10,4,'EG-c22b','ค่าใช้จ่ายสำหรับโครงการกำลังงใจ',NULL,NULL,0,1,NULL,'2026-01-01 07:42:31','2026-01-01 07:42:31',NULL,NULL),(11,4,'EG-919e','ค่าใช้จ่ายโครงการส่งเสริมความปลอดภัยด้านการท่องเที่ยว',NULL,NULL,0,1,NULL,'2026-01-01 07:42:31','2026-01-01 07:42:31',NULL,NULL),(12,4,'EG-02cf','ค่าใช้จ่ายโครงการพัฒนาทักษะดิจิทัลสำหรับบุคลากรภาครัฐเพื่อการขับเคลื่อนรัฐบาลดิจิทัล',NULL,NULL,0,1,NULL,'2026-01-01 07:42:31','2026-01-01 07:42:31',NULL,NULL),(13,4,'EG-c2ad','ค่าใช้จ่ายในการพัฒนาระบบบริหารเพื่อต่อต้านการทุจริตและส่งเสริมคุ้มครองจริยธรรม',NULL,NULL,0,1,NULL,'2026-01-01 07:42:31','2026-01-01 07:42:31',NULL,NULL);
/*!40000 ALTER TABLE `expense_groups` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `expense_items`
--

DROP TABLE IF EXISTS `expense_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `expense_items` (
  `id` int NOT NULL AUTO_INCREMENT,
  `expense_group_id` int DEFAULT NULL,
  `expense_type_id` int DEFAULT NULL,
  `parent_id` int DEFAULT NULL,
  `code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name_th` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name_en` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `level` int DEFAULT '0' COMMENT 'ระดับ 0-5 ตาม CSV รายการ 0-5',
  `is_header` tinyint(1) DEFAULT '0' COMMENT 'เป็นหัวข้อหลักหรือไม่',
  `requires_quantity` tinyint(1) DEFAULT '1' COMMENT 'ต้องระบุจำนวนหรือไม่',
  `default_unit` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'คน' COMMENT 'หน่วยนับเริ่มต้น',
  `sort_order` int DEFAULT '0',
  `is_active` tinyint(1) DEFAULT '1',
  `deleted_at` timestamp NULL DEFAULT NULL COMMENT 'Soft delete',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` int DEFAULT NULL,
  `updated_by` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_expense_group` (`expense_group_id`),
  KEY `idx_parent` (`parent_id`),
  KEY `idx_level` (`level`),
  KEY `idx_is_active` (`is_active`),
  KEY `fk_items_expense_type` (`expense_type_id`),
  CONSTRAINT `expense_items_ibfk_1` FOREIGN KEY (`expense_group_id`) REFERENCES `expense_groups` (`id`) ON DELETE SET NULL,
  CONSTRAINT `expense_items_ibfk_2` FOREIGN KEY (`parent_id`) REFERENCES `expense_items` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_items_expense_type` FOREIGN KEY (`expense_type_id`) REFERENCES `expense_types` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=78 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='รายการรายจ่าย (Hierarchical 6 levels)';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `expense_items`
--

LOCK TABLES `expense_items` WRITE;
/*!40000 ALTER TABLE `expense_items` DISABLE KEYS */;
INSERT INTO `expense_items` VALUES (1,1,1,NULL,'EI-b9a2','เงินเดือน',NULL,NULL,0,1,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-05 15:52:42',NULL,NULL),(2,1,1,1,'EI-6a9e','อัตราเดิม',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(3,1,1,1,'EI-f7d4','อัตราใหม่',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(4,1,1,1,'EI-3879','เงินอื่นที่จ่ายควบกับเงินเดือน',NULL,NULL,1,1,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-05 15:52:42',NULL,NULL),(5,1,1,4,'EI-5df0','เงินประจำตำแหน่ง',NULL,NULL,3,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(6,1,1,5,'EI-0a26','เงินประจำตำแหน่ง (บริหารและอำนวยการ)',NULL,NULL,4,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(7,1,1,5,'EI-175b','เงินประจำตำแหน่ง (วิชาการ)',NULL,NULL,4,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(8,1,1,5,'EI-e8a1','เงินประจำตำแหน่งประเภทวิชาชีพเฉพาะ (วช) /เชี่ยวชาญเฉพาะ (ชช.)',NULL,NULL,4,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(9,1,1,15,'EI-f5ac','ค่าตอบแทนรายเดือนเท่ากับเงินประจำตำแหน่งประเภทวิชาชีพเฉพาะ ตำแหน่งนักวิชาการคอมพิวเตอร์',NULL,NULL,5,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-05 15:49:07',NULL,NULL),(10,1,1,15,'EI-425b','ค่าตอบแทนรายเดือนเท่ากับเงินประจำตำแหน่งประเภทวิชาชีพเฉพาะ ตำแหน่งวิศวกร/สถาปนิก',NULL,NULL,5,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-05 15:49:08',NULL,NULL),(11,1,1,4,'EI-2708','ค่าตอบแทนรายเดือนสำหรับข้าราชการ',NULL,NULL,2,1,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-05 15:52:42',NULL,NULL),(12,1,1,11,'EI-8db4','ค่าตอบแทนรายเดือนเท่ากับเงินประจำตำแหน่ง',NULL,NULL,3,1,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-05 15:52:42',NULL,NULL),(13,1,1,12,'EI-d4d2','ค่าตอบแทนรายเดือนเท่ากับเงินประจำตำแหน่ง (บริหารและอำนวยการ)',NULL,NULL,5,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(14,1,1,12,'EI-e73e','ค่าตอบแทนรายเดือนเท่ากับเงินประจำตำแหน่ง (วิชาการ)',NULL,NULL,5,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(15,1,1,12,'EI-18f6','ค่าตอบแทนรายเดือนเท่ากับเงินประจำตำแหน่งประเภทวิชาชีพเฉพาะ (วช) /เชี่ยวชาญเฉพาะ (ชช.)',NULL,NULL,4,1,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-05 15:52:29',NULL,NULL),(16,1,1,11,'EI-0aeb','เงินค่าตอบแทนรายเดือนสำหรับข้าราชการระดับ 8 และ 8ว',NULL,NULL,4,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(17,1,1,4,'EI-e0a6','เงินช่วยเหลือการครองชีพข้าราชการระดับต้น',NULL,NULL,3,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(18,1,1,4,'EI-245f','เงิน พ.ต.ก.  (เงินเพิ่มตำแหน่งที่มีเหตุพิเศษของข้าราชการพลเรือนสำหรับผู้ปฏิบัติงานด้านนิติกร)',NULL,NULL,3,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(19,1,1,4,'EI-9472','เงิน พ.พ.ด. (เงินเพิ่มพิเศษสำหรับผู้ปฏิบัติงานด้านพัสดุ)',NULL,NULL,3,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(20,1,1,4,'EI-dd61','เงิน พ.ส.ร. (เงินเพิ่มพิเศษสำหรับการสู้รบ)',NULL,NULL,3,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(21,1,1,4,'EI-cbb6','เงิน สปพ. (เงินสวัสดิการสำหรับการปฏิบัติงานประจำสำนักงานในพื้นที่พิเศษ)',NULL,NULL,3,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(22,1,1,NULL,'EI-c2dc','ค่าจ้างประจำ',NULL,NULL,1,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(23,1,1,22,'EI-6a9e','อัตราเดิม',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(24,1,1,22,'EI-f7d4','อัตราใหม่',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(25,1,1,22,'EI-4e21','เงินอื่นที่จ่ายควบกับค่าจ้างประจำ',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(26,1,1,25,'EI-3e85','ค่าตอบแทนรายเดือนลูกจ้างประจำ',NULL,NULL,3,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(27,1,1,25,'EI-f475','เงินช่วยเหลือค่าครองชีพ',NULL,NULL,3,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(28,1,1,25,'EI-dd61','เงิน พ.ส.ร. (เงินเพิ่มพิเศษสำหรับการสู้รบ)',NULL,NULL,3,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(29,2,1,NULL,'EI-6a00','ค่าตอบแทนพนักงานราชการ',NULL,NULL,1,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(30,2,1,29,'EI-6a9e','อัตราเดิม',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(31,2,1,29,'EI-f7d4','อัตราใหม่',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(32,2,1,29,'EI-c12f','เงินอื่นที่จ่ายควบกับค่าตอบแทนพนักงานราชการ',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(33,2,1,32,'EI-a894','เงินช่วยเหลือการครองชีพชั่วคราวพนักงานราชการ',NULL,NULL,3,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(34,3,2,NULL,'EI-6657','ค่าตอบแทน',NULL,NULL,1,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(35,3,2,34,'EI-1449','ค่าเช่าบ้าน',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(36,3,2,34,'EI-8d18','ค่าตอบแทนพิเศษเงินเดือนเต็มขั้น',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(37,3,2,34,'EI-2c25','ค่าตอบแทนพิเศษค่าจ้างเต็มขั้น',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(38,3,2,34,'EI-439f','ค่าตอบแทนพิเศษรายเดือนให้แก่เจ้าหน้าที่ผู้ปฎิบัติงานในพื้นที่จังหวัดชายแดนภาคใต้',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(39,3,2,NULL,'EI-ab85','ค่าใช้สอย',NULL,NULL,1,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(40,3,2,39,'EI-be93','เงินสมทบกองทุนประกันสังคม',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(41,3,2,34,'EI-7d96','ค่าตอบแทนผู้ปฏิบัติงานให้ทางราชการ',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(42,3,2,34,'EI-e442','ค่าตอบแทนการปฏิบัติงานนอกเวลาราชการ',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(43,3,2,34,'EI-6c1c','ค่าเบี้ยประชุมกรรมการ',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(44,3,2,34,'EI-7528','ค่าตอบแทนเหมาจ่ายแทนการจัดหารถประจำตำแหน่ง',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(45,3,2,34,'EI-33c0','ค่าตอบแทนการปฏิบัติงานของคณะกรรมการตรวจสอบและประเมินผลประจำกระทรวงยุติธรรม',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(46,3,2,39,'EI-5e20','ค่าเบี้ยเลี้ยง ค่าเช่าที่พักและค่าพาหนะ',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(47,3,2,39,'EI-c63b','ค่าซ่อมแซมยานพาหนะและขนส่ง',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(48,3,2,39,'EI-c995','ค่าซ่อมแซมครุภัณฑ์',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(49,3,2,39,'EI-7353','ค่าเช่าเครื่องถ่ายเอกสารระบบดิจิทัล',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(50,3,2,39,'EI-bd72','ค่าเช่ารถยนต์ประจำตำแหน่งปลัดกระทรวงยุติธรรม พร้อมพนักงานขับรถยนต์',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(51,3,2,39,'EI-af74','ค่าเช่ารถยนต์ประจำตำแหน่งรัฐมนตรีว่าการกระทรวงยุติธรรม พร้อมพนักงานขับรถยนต์',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(52,3,2,39,'EI-b911','ค่าจ้างเหมาบุคลากรช่วยปฏิบัติงาน',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(53,3,2,39,'EI-c95e','ค่ารับรองและพิธีการ',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(54,3,2,39,'EI-dd7b','ค่าธรรมเนียม',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(55,3,2,39,'EI-c860','ค่าใช้จ่ายเพื่อการขับเคลื่อนนโยบายกระทรวงยุติธรรม',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(56,3,2,39,'EI-373b','ค่าธรรมเนียมเก็บขนขยะมูลฝอย',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(57,3,2,39,'EI-6382','โครงการติดตามนโยบายและตรวจราชการหน่วยงานในสังกัดกระทรวงยุติธรรม ของผู้บริหารกระทรวงยุติธรรม',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(58,3,2,39,'EI-193b','ค่าใช้จ่ายในการพิธีรับพระราชทานเครื่องราชอิสริยากรณ์ ชั้นสายสะพาย เบื้องหน้าพระบรมฉายาลักษณ์พระบาทสมเด็จพระเจ้าอยู่หัว',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(59,3,2,39,'EI-50c2','โครงการจัดงานวันสถาปนากระทรวงยุติธรรม ครบรอบ 135 ปี',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(60,3,2,39,'EI-ae08','ค่าจ้างเหมาพนักงานขับรถยนต์ (เพิ่มเติม)',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(61,3,2,39,'EI-cad3','โครงการบริหารงานการรักษาความปลอดภัยในอาคารและพื้นที่ี่กระทรวงยุติธรรม',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(62,3,2,39,'EI-e31a','การจ้างเหมาบริการเพื่อจัดทำข้อมูลสนับสนุนเพื่อประกอบการกำหนดนโยบายของผู้บริหาร',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(63,3,2,39,'EI-ae50','ค่าธรรมเนียมฝากมาตรวัดน้ำ',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(64,3,2,39,'EI-66dd','ค่าจ้างเหมาบริการ',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(65,3,2,39,'EI-69cf','ค่าบำรุงรักษาระบบเทคโนโลยีสารสนเทศ',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(66,3,2,39,'EI-b1ae','ค่าใช้จ่ายในการจัดหาหรือการต่อลิขสิทธิ์',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(67,3,2,39,'EI-da24','ค่าใช้จ่ายในการบริหารจัดการเชิงกลยุทธ์',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(68,3,2,39,'EI-54b6','ค่าใช้จ่ายในการพัฒนาระบบบริหาร',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(69,3,2,39,'EI-914f','ค่าใช้จ่ายในการสัมมนาและฝึกอบรม',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(70,3,2,NULL,'EI-7e41','วัสดุ',NULL,NULL,1,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(71,5,3,NULL,'EI-4bbc','ค่าครุภัณฑ์',NULL,NULL,1,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(72,5,3,71,'EI-a3fc','ครุภัณฑ์คอมพิวเตอร์',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(73,5,3,NULL,'EI-3cf9','ที่ดินและสิ่งก่อสร้าง',NULL,NULL,1,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(74,5,3,71,'EI-d4b3','ครุภัณฑ์สำนักงาน',NULL,NULL,2,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(75,5,3,NULL,'EI-a940','ค่าที่ดินและสิ่งก่อสร้าง',NULL,NULL,1,0,1,'คน',0,1,NULL,'2026-01-01 07:42:31','2026-01-04 17:18:49',NULL,NULL),(77,3,2,39,NULL,'เงินสมทบกองทุนเงินทดแทน',NULL,NULL,2,0,1,'คน',1,1,NULL,'2026-01-04 14:12:10','2026-01-04 17:18:49',NULL,NULL);
/*!40000 ALTER TABLE `expense_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `expense_types`
--

DROP TABLE IF EXISTS `expense_types`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `expense_types` (
  `id` int NOT NULL AUTO_INCREMENT,
  `code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name_th` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `sort_order` int DEFAULT '0',
  `is_active` tinyint(1) DEFAULT '1',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `expense_types`
--

LOCK TABLES `expense_types` WRITE;
/*!40000 ALTER TABLE `expense_types` DISABLE KEYS */;
INSERT INTO `expense_types` VALUES (1,'ET-dda6','งบบุคลากร',0,1,'2026-01-01 07:42:31',NULL),(2,'ET-57d1','งบดำเนินงาน',0,1,'2026-01-01 07:42:31',NULL),(3,'ET-914f','งบลงทุน',0,1,'2026-01-01 07:42:31',NULL),(4,'ET-dc9b','งบรายจ่ายอื่น',0,1,'2026-01-01 07:42:31',NULL),(5,'ET-8d6b','งบเงินอุดหนุน',0,1,'2026-01-01 07:42:31',NULL);
/*!40000 ALTER TABLE `expense_types` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `files`
--

DROP TABLE IF EXISTS `files`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `files` (
  `id` int NOT NULL AUTO_INCREMENT,
  `folder_id` int DEFAULT NULL,
  `request_id` int DEFAULT NULL,
  `organization_id` int DEFAULT NULL,
  `original_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `stored_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_path` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_type` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'pdf, xlsx, png, etc.',
  `file_size` int NOT NULL COMMENT 'Size in bytes',
  `mime_type` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `uploaded_by` int NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `uploaded_by` (`uploaded_by`),
  KEY `idx_folder` (`folder_id`),
  KEY `idx_files_org` (`organization_id`),
  KEY `idx_files_request` (`request_id`),
  CONSTRAINT `files_ibfk_1` FOREIGN KEY (`folder_id`) REFERENCES `folders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `files_ibfk_2` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_files_organization` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_files_request` FOREIGN KEY (`request_id`) REFERENCES `budget_requests` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `files`
--

LOCK TABLES `files` WRITE;
/*!40000 ALTER TABLE `files` DISABLE KEYS */;
/*!40000 ALTER TABLE `files` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `fiscal_years`
--

DROP TABLE IF EXISTS `fiscal_years`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `fiscal_years` (
  `id` int NOT NULL AUTO_INCREMENT,
  `year` int NOT NULL COMMENT 'ปี พ.ศ.',
  `start_date` date NOT NULL COMMENT 'วันเริ่มต้นปีงบประมาณ',
  `end_date` date NOT NULL COMMENT 'วันสิ้นสุดปีงบประมาณ',
  `is_current` tinyint(1) DEFAULT '0' COMMENT 'ปีงบประมาณปัจจุบัน',
  `is_closed` tinyint(1) DEFAULT '0' COMMENT 'ปิดปีงบประมาณแล้ว',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `year` (`year`),
  KEY `idx_fiscal_years_current` (`is_current`),
  KEY `idx_fiscal_years_year` (`year`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `fiscal_years`
--

LOCK TABLES `fiscal_years` WRITE;
/*!40000 ALTER TABLE `fiscal_years` DISABLE KEYS */;
INSERT INTO `fiscal_years` VALUES (1,2566,'2022-10-01','2023-09-30',0,1,'2025-12-14 04:26:01','2025-12-14 04:26:01'),(2,2567,'2023-10-01','2024-09-30',0,1,'2025-12-14 04:26:01','2025-12-14 04:26:01'),(3,2568,'2024-10-01','2025-09-30',0,0,'2025-12-14 04:26:01','2026-01-10 08:13:37'),(4,2569,'2025-10-01','2026-09-30',1,0,'2025-12-14 04:26:01','2026-01-10 08:13:37'),(5,2570,'2026-10-01','2027-09-30',0,0,'2025-12-14 04:29:13','2026-01-15 15:01:59');
/*!40000 ALTER TABLE `fiscal_years` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `folders`
--

DROP TABLE IF EXISTS `folders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `folders` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `fiscal_year` int DEFAULT NULL COMMENT 'ปีงบประมาณ (2568, 2569, ...)',
  `organization_id` int DEFAULT NULL,
  `budget_category_id` int DEFAULT NULL COMMENT 'เชื่อมกับหมวดหมู่งบประมาณ (ถ้ามี)',
  `parent_id` int DEFAULT NULL COMMENT 'โฟลเดอร์แม่ (สำหรับโฟลเดอร์ที่สร้างเอง)',
  `folder_path` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'เส้นทางเต็มของโฟลเดอร์',
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `is_system` tinyint(1) DEFAULT '0' COMMENT '1 = สร้างจากระบบ, 0 = สร้างเอง',
  `created_by` int NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `system_root_key` varchar(64) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_vault_system_root` (`system_root_key`),
  KEY `parent_id` (`parent_id`),
  KEY `created_by` (`created_by`),
  KEY `idx_fiscal_year` (`fiscal_year`),
  KEY `idx_category` (`budget_category_id`),
  KEY `idx_folders_org` (`organization_id`,`fiscal_year`),
  CONSTRAINT `fk_folders_organization` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`) ON DELETE SET NULL,
  CONSTRAINT `folders_ibfk_1` FOREIGN KEY (`parent_id`) REFERENCES `folders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `folders_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `folders`
--

LOCK TABLES `folders` WRITE;
/*!40000 ALTER TABLE `folders` DISABLE KEYS */;
INSERT INTO `folders` (`id`, `name`, `fiscal_year`, `organization_id`, `budget_category_id`, `parent_id`, `folder_path`, `description`, `is_system`, `created_by`, `created_at`, `updated_at`) VALUES (1,'งบบุคลากร',2568,NULL,1,NULL,'2568/งบบุคลากร',NULL,1,2,'2025-12-17 13:16:15','2025-12-17 13:16:15'),(2,'งบดำเนินงาน',2568,NULL,20,NULL,'2568/งบดำเนินงาน',NULL,1,2,'2025-12-17 13:16:15','2025-12-17 13:16:15'),(3,'ส่วนกลาง',2569,NULL,NULL,NULL,'2569/ส่วนกลาง','โฟลเดอร์ส่วนกลาง สำหรับเอกสารที่ทุกหน่วยงานเข้าถึงได้',1,2,'2026-01-13 18:33:21','2026-01-13 18:33:21'),(4,'กองบริหารทรัพยากรบุคคล',2569,3,NULL,NULL,'2569/กองบริหารทรัพยากรบุคคล','',0,2,'2026-01-14 11:24:20','2026-01-14 11:24:20');
/*!40000 ALTER TABLE `folders` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `kpi_actuals`
--

DROP TABLE IF EXISTS `kpi_actuals`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `kpi_actuals` (
  `id` int NOT NULL AUTO_INCREMENT,
  `kpi_target_id` int NOT NULL COMMENT 'FK: kpi_targets.id',
  `actual_value` decimal(15,2) NOT NULL COMMENT 'ค่าจริงที่วัดได้',
  `recorded_date` date NOT NULL COMMENT 'วันที่บันทึกผล',
  `achievement_rate` decimal(5,2) DEFAULT NULL COMMENT 'อัตราความสำเร็จ (%)',
  `variance` decimal(15,2) DEFAULT NULL COMMENT 'ผลต่างจากเป้า',
  `status` enum('achieved','warning','critical','pending','exceeded') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'pending' COMMENT 'สถานะผลลัพธ์',
  `supporting_data` json DEFAULT NULL COMMENT 'ข้อมูลเพิ่มเติม (JSON format)',
  `source_reference` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'อ้างอิงแหล่งข้อมูล',
  `remarks` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT 'หมายเหตุ',
  `verified_by` int DEFAULT NULL COMMENT 'ผู้ตรวจสอบ (FK: users)',
  `verified_at` timestamp NULL DEFAULT NULL COMMENT 'วันที่ตรวจสอบ',
  `verification_notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT 'บันทึกการตรวจสอบ',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` int DEFAULT NULL,
  `updated_by` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_target` (`kpi_target_id`),
  KEY `idx_recorded_date` (`recorded_date`),
  KEY `idx_status` (`status`),
  KEY `idx_verified` (`verified_by`,`verified_at`),
  KEY `idx_created_at` (`created_at`),
  CONSTRAINT `kpi_actuals_ibfk_1` FOREIGN KEY (`kpi_target_id`) REFERENCES `kpi_targets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='ผลการดำเนินงานจริง KPI';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `kpi_actuals`
--

LOCK TABLES `kpi_actuals` WRITE;
/*!40000 ALTER TABLE `kpi_actuals` DISABLE KEYS */;
INSERT INTO `kpi_actuals` VALUES (1,1,20.00,'2024-12-31',80.00,-5.00,'warning',NULL,NULL,NULL,NULL,NULL,NULL,'2026-01-01 08:09:57','2026-01-01 08:09:57',NULL,NULL);
/*!40000 ALTER TABLE `kpi_actuals` ENABLE KEYS */;
UNLOCK TABLES;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;

--
-- Table structure for table `kpi_definitions`
--

DROP TABLE IF EXISTS `kpi_definitions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `kpi_definitions` (
  `id` int NOT NULL AUTO_INCREMENT,
  `kpi_source_id` int NOT NULL COMMENT 'FK: kpi_sources.id',
  `code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'รหัส KPI',
  `name_th` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'ชื่อ KPI',
  `name_en` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'English name',
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT 'คำอธิบาย KPI',
  `metric_type` enum('disbursement_pct','approval_count','processing_time','project_count','activity_completed','percentage','amount','count','days','ratio','custom') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'percentage' COMMENT 'ประเภท metric',
  `calculation_method` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT 'วิธีการคำนวณ (SQL หรือ formula)',
  `unit` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT '%' COMMENT 'หน่วยวัด (%, บาท, ครั้ง, วัน, โครงการ, กิจกรรม)',
  `has_target` tinyint(1) DEFAULT '1' COMMENT 'มี target หรือไม่',
  `target_type` enum('fixed','cumulative','average','minimum','maximum') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'fixed' COMMENT 'ประเภท target',
  `display_format` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT '0.00' COMMENT 'รูปแบบการแสดงผล',
  `color_good` varchar(7) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT '#22c55e' COMMENT 'สีเขียว (ผลดี)',
  `color_warning` varchar(7) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT '#f59e0b' COMMENT 'สีเหลือง (เตือน)',
  `color_bad` varchar(7) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT '#ef4444' COMMENT 'สีแดง (ผลไม่ดี)',
  `icon` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'ไอคอน (e.g. chart-line, clock, folder)',
  `fiscal_year` int DEFAULT '2569',
  `sort_order` int DEFAULT '0',
  `is_active` tinyint(1) DEFAULT '1',
  `deleted_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` int DEFAULT NULL,
  `updated_by` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_source_code_year` (`kpi_source_id`,`code`,`fiscal_year`),
  KEY `idx_source` (`kpi_source_id`),
  KEY `idx_metric_type` (`metric_type`),
  KEY `idx_fiscal_year` (`fiscal_year`),
  KEY `idx_is_active` (`is_active`),
  KEY `idx_code` (`code`),
  CONSTRAINT `kpi_definitions_ibfk_1` FOREIGN KEY (`kpi_source_id`) REFERENCES `kpi_sources` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='นิยาม KPI';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `kpi_definitions`
--

LOCK TABLES `kpi_definitions` WRITE;
/*!40000 ALTER TABLE `kpi_definitions` DISABLE KEYS */;
INSERT INTO `kpi_definitions` VALUES (1,1,'DISB_PCT','เปอร์เซ็นต์การเบิกจ่าย',NULL,NULL,'disbursement_pct',NULL,'%',1,'cumulative','0.00','#22c55e','#f59e0b','#ef4444',NULL,2569,1,1,NULL,'2026-01-01 08:04:17','2026-01-01 08:04:17',NULL,NULL),(2,1,'APPROVAL_CNT','จำนวนการอนุมัติ',NULL,NULL,'approval_count',NULL,'รายการ',1,'cumulative','0.00','#22c55e','#f59e0b','#ef4444',NULL,2569,2,1,NULL,'2026-01-01 08:04:17','2026-01-01 08:04:17',NULL,NULL),(3,2,'PROC_TIME','ระยะเวลาดำเนินการ',NULL,NULL,'processing_time',NULL,'วัน',1,'average','0.00','#22c55e','#f59e0b','#ef4444',NULL,2569,3,1,NULL,'2026-01-01 08:04:17','2026-01-01 08:04:17',NULL,NULL),(4,3,'PROJECT_CNT','จำนวนโครงการที่ดำเนินการ',NULL,NULL,'project_count',NULL,'โครงการ',1,'cumulative','0.00','#22c55e','#f59e0b','#ef4444',NULL,2569,4,1,NULL,'2026-01-01 08:04:17','2026-01-01 08:04:17',NULL,NULL),(5,3,'ACT_COMPLETE','จำนวนกิจกรรมที่ดำเนินการแล้วเสร็จ',NULL,NULL,'activity_completed',NULL,'กิจกรรม',1,'cumulative','0.00','#22c55e','#f59e0b','#ef4444',NULL,2569,5,1,NULL,'2026-01-01 08:04:17','2026-01-01 08:04:17',NULL,NULL);
/*!40000 ALTER TABLE `kpi_definitions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `kpi_sources`
--

DROP TABLE IF EXISTS `kpi_sources`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `kpi_sources` (
  `id` int NOT NULL AUTO_INCREMENT,
  `code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'รหัสแหล่ง',
  `name_th` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'ชื่อแหล่งข้อมูล',
  `name_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'English name',
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT 'รายละเอียด',
  `is_system` tinyint(1) DEFAULT '0' COMMENT 'ระบบกำหนด (ไม่สามารถลบได้)',
  `sort_order` int DEFAULT '0',
  `is_active` tinyint(1) DEFAULT '1',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  KEY `idx_code` (`code`),
  KEY `idx_is_active` (`is_active`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='แหล่งข้อมูล KPI';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `kpi_sources`
--

LOCK TABLES `kpi_sources` WRITE;
/*!40000 ALTER TABLE `kpi_sources` DISABLE KEYS */;
INSERT INTO `kpi_sources` VALUES (1,'ACT_FY','พรบ รายจ่ายงบประมาณประจำปี','Annual Appropriation Act',NULL,1,1,1,'2026-01-01 08:04:17','2026-01-01 08:04:17'),(2,'CGD','กรมบัญชีกลาง','Comptroller General Department',NULL,1,2,1,'2026-01-01 08:04:17','2026-01-01 08:04:17'),(3,'MIN_PLAN','แผนกระทรวงยุติธรรม','Ministry of Justice Plan',NULL,1,3,1,'2026-01-01 08:04:17','2026-01-01 08:04:17'),(4,'OPS_PLAN','แผนสำนักงานปลัดกระทรวงยุติธรรม','Permanent Secretary Office Plan',NULL,1,4,1,'2026-01-01 08:04:17','2026-01-01 08:04:17'),(5,'POLICY','นโยบาย/ข้อสั่งการ','Policy/Directive',NULL,1,5,1,'2026-01-01 08:04:17','2026-01-01 08:04:17'),(6,'CUSTOM','กำหนดเอง','Custom',NULL,0,99,1,'2026-01-01 08:04:17','2026-01-01 08:04:17');
/*!40000 ALTER TABLE `kpi_sources` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `kpi_targets`
--

DROP TABLE IF EXISTS `kpi_targets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `kpi_targets` (
  `id` int NOT NULL AUTO_INCREMENT,
  `kpi_definition_id` int NOT NULL COMMENT 'FK: kpi_definitions.id',
  `budget_line_item_id` int DEFAULT NULL COMMENT 'FK: budget_line_items.id (ถ้าเฉพาะเจาะจง)',
  `budget_type_id` int DEFAULT NULL COMMENT 'FK: budget_types.id (ถ้าระดับ type)',
  `plan_id` int DEFAULT NULL COMMENT 'FK: plans.id (ถ้าระดับ plan)',
  `project_id` int DEFAULT NULL COMMENT 'FK: projects.id (ถ้าระดับ project)',
  `activity_id` int DEFAULT NULL COMMENT 'FK: activities.id (ถ้าระดับ activity)',
  `organization_id` int DEFAULT NULL COMMENT 'FK: organizations.id (ถ้าระดับ org)',
  `fiscal_year` int NOT NULL DEFAULT '2569',
  `period_type` enum('yearly','quarterly','monthly','weekly') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'yearly' COMMENT 'ประเภทช่วงเวลา',
  `period_value` int DEFAULT NULL COMMENT 'ค่าช่วงเวลา: Q1-4 (1-4), Month (1-12), Week (1-52), NULL=yearly',
  `period_start_date` date DEFAULT NULL COMMENT 'วันเริ่มต้นช่วง (สำหรับ weekly)',
  `period_end_date` date DEFAULT NULL COMMENT 'วันสิ้นสุดช่วง (สำหรับ weekly)',
  `target_value` decimal(15,2) NOT NULL COMMENT 'ค่าเป้าหมาย',
  `threshold_warning` decimal(15,2) DEFAULT NULL COMMENT 'ขีดเตือน (เหลือง) - ต่ำกว่านี้เริ่มเตือน',
  `threshold_critical` decimal(15,2) DEFAULT NULL COMMENT 'ขีดวิกฤต (แดง) - ต่ำกว่านี้วิกฤต',
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT 'หมายเหตุ',
  `is_active` tinyint(1) DEFAULT '1',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` int DEFAULT NULL,
  `updated_by` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_kpi_def` (`kpi_definition_id`),
  KEY `idx_fiscal_year` (`fiscal_year`),
  KEY `idx_period` (`period_type`,`period_value`),
  KEY `idx_period_dates` (`period_start_date`,`period_end_date`),
  KEY `idx_budget_line` (`budget_line_item_id`),
  KEY `idx_project` (`project_id`),
  KEY `idx_activity` (`activity_id`),
  KEY `budget_type_id` (`budget_type_id`),
  KEY `plan_id` (`plan_id`),
  KEY `organization_id` (`organization_id`),
  KEY `idx_is_active` (`is_active`),
  CONSTRAINT `kpi_targets_ibfk_1` FOREIGN KEY (`kpi_definition_id`) REFERENCES `kpi_definitions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `kpi_targets_ibfk_2` FOREIGN KEY (`budget_line_item_id`) REFERENCES `budget_line_items` (`id`) ON DELETE CASCADE,
  CONSTRAINT `kpi_targets_ibfk_3` FOREIGN KEY (`budget_type_id`) REFERENCES `budget_types` (`id`) ON DELETE CASCADE,
  CONSTRAINT `kpi_targets_ibfk_4` FOREIGN KEY (`plan_id`) REFERENCES `plans` (`id`) ON DELETE CASCADE,
  CONSTRAINT `kpi_targets_ibfk_5` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `kpi_targets_ibfk_6` FOREIGN KEY (`activity_id`) REFERENCES `activities` (`id`) ON DELETE CASCADE,
  CONSTRAINT `kpi_targets_ibfk_7` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chk_period_value` CHECK ((((`period_type` = _utf8mb4'yearly') and (`period_value` is null)) or ((`period_type` = _utf8mb4'quarterly') and (`period_value` between 1 and 4)) or ((`period_type` = _utf8mb4'monthly') and (`period_value` between 1 and 12)) or ((`period_type` = _utf8mb4'weekly') and (`period_value` between 1 and 52)))),
  CONSTRAINT `chk_weekly_dates` CHECK (((`period_type` <> _utf8mb4'weekly') or ((`period_start_date` is not null) and (`period_end_date` is not null))))
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='เป้าหมาย KPI ตามช่วงเวลา';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `kpi_targets`
--

LOCK TABLES `kpi_targets` WRITE;
/*!40000 ALTER TABLE `kpi_targets` DISABLE KEYS */;
INSERT INTO `kpi_targets` VALUES (1,1,NULL,NULL,NULL,NULL,NULL,NULL,2569,'quarterly',1,NULL,NULL,25.00,22.50,17.50,NULL,1,'2026-01-01 08:09:57','2026-01-01 08:09:57',NULL,NULL);
/*!40000 ALTER TABLE `kpi_targets` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notifications`
--

DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notifications` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `type` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'e.g. approval_request, approved, rejected',
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `link` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_read` tinyint(1) DEFAULT '0',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_read` (`user_id`,`is_read`),
  CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notifications`
--

LOCK TABLES `notifications` WRITE;
/*!40000 ALTER TABLE `notifications` DISABLE KEYS */;
INSERT INTO `notifications` VALUES (1,2,'approved','คำขอได้รับการอนุมัติ','งบประมาณของคุณได้รับการอนุมัติแล้ว','/requests',1,'2026-06-14 09:00:00'),(2,2,'approved','คำขอได้รับการอนุมัติ','คำขอทดสอบอนุมัติ 1787412711748','/requests/504',1,'2026-08-22 22:31:58'),(3,2,'rejected','คำขอถูกปฏิเสธ','คำขอทดสอบปฏิเสธ 1787412725816 — งบประมาณไม่เพียงพอ','/requests/505',1,'2026-08-22 22:32:12');
/*!40000 ALTER TABLE `notifications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `organizations`
--

DROP TABLE IF EXISTS `organizations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `organizations` (
  `id` int NOT NULL AUTO_INCREMENT,
  `parent_id` int DEFAULT NULL,
  `code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name_th` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `abbreviation` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `budget_allocated` decimal(15,2) DEFAULT '0.00',
  `level` int NOT NULL DEFAULT '0' COMMENT 'ระดับ: 0=กระทรวง, 1=กรม, 2=กอง/สำนัก, 3=กลุ่มงาน, 4=จังหวัด/ส่วนราชการ',
  `org_type` enum('ministry','department','division','section','province','office') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'division' COMMENT 'ประเภทหน่วยงาน: กระทรวง/กรม/กอง/กลุ่มงาน/จังหวัด/ส่วนราชการ',
  `province_code` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'รหัสจังหวัด (สำหรับหน่วยงานส่วนภูมิภาค)',
  `district_code` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'รหัสอำเภอ 4 หลัก (เฉพาะสำนักงานสาขา L5)',
  `region` enum('central','regional','provincial','central_in_region') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'central',
  `contact_phone` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'เบอร์โทรศัพท์',
  `contact_email` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'อีเมล',
  `address` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT 'ที่อยู่',
  `sort_order` int DEFAULT '0',
  `is_active` tinyint(1) DEFAULT '1',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  KEY `idx_org_type` (`org_type`),
  KEY `idx_org_region` (`region`),
  KEY `idx_org_province` (`province_code`),
  KEY `fk_organizations_parent_id` (`parent_id`),
  KEY `idx_org_district` (`district_code`),
  CONSTRAINT `fk_organizations_district` FOREIGN KEY (`district_code`) REFERENCES `districts` (`code`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_organizations_parent_id` FOREIGN KEY (`parent_id`) REFERENCES `organizations` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=170 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `organizations`
--

LOCK TABLES `organizations` WRITE;
/*!40000 ALTER TABLE `organizations` DISABLE KEYS */;
INSERT INTO `organizations` VALUES (1,NULL,'MN-2044','กระทรวงยุติธรรม',NULL,0.00,0,'ministry',NULL,NULL,'central',NULL,NULL,NULL,0,0,'2026-01-01 07:42:31','2026-06-17 16:14:33'),(2,1,'DP-0869','สำนักงานปลัดกระทรวงยุติธรรม',NULL,0.00,1,'department',NULL,NULL,'central',NULL,NULL,NULL,0,0,'2026-01-01 07:42:31','2026-06-17 16:14:33'),(3,2,'DV-5bc1','กองบริหารทรัพยากรบุคคล',NULL,0.00,2,'division',NULL,NULL,'central',NULL,NULL,NULL,0,0,'2026-01-01 07:42:31','2026-06-17 16:14:33'),(4,3,'SC-ff2b','กลุ่มงานระบบข้อมูลบุคคล ค่าตอบแทนและบำเหน็จความชอบ',NULL,0.00,3,'section',NULL,NULL,'central',NULL,NULL,NULL,0,0,'2026-01-01 07:42:31','2026-06-17 16:14:33'),(5,NULL,'MOJ','กระทรวงยุติธรรม','ยธ.',0.00,0,'ministry',NULL,NULL,'central',NULL,NULL,NULL,1,1,'2026-06-17 16:14:33','2026-06-17 16:14:33'),(6,5,'MOJ-OPS','สำนักงานปลัดกระทรวงยุติธรรม','สป.ยธ.',0.00,1,'department',NULL,NULL,'central',NULL,NULL,NULL,1,1,'2026-06-17 16:14:33','2026-06-17 16:14:33'),(7,5,'MOJ-EXT-LAW','เนติบัณฑิตยสภา/สภาทนายความ',NULL,0.00,1,'office',NULL,NULL,'central',NULL,NULL,NULL,99,1,'2026-06-17 16:14:33','2026-06-17 16:14:33'),(8,6,'OPS-STRAT','กองยุทธศาสตร์และแผนงาน',NULL,0.00,2,'division',NULL,NULL,'central',NULL,NULL,NULL,1,1,'2026-06-17 16:14:33','2026-06-17 16:14:33'),(9,6,'OPS-PROV','กองประสานราชการยุติธรรมจังหวัด',NULL,0.00,2,'division',NULL,NULL,'central',NULL,NULL,NULL,2,1,'2026-06-17 16:14:33','2026-06-17 16:14:33'),(10,6,'OPS-VOC','สำนักงานส่งเสริมสัมมาชีพและผลิตภัณฑ์เพื่อการพัฒนาพฤตินิสัย',NULL,0.00,2,'division',NULL,NULL,'central',NULL,NULL,NULL,3,1,'2026-06-17 16:14:33','2026-06-17 16:14:33'),(11,6,'OPS-SC','ศูนย์บริการร่วม กระทรวงยุติธรรม',NULL,0.00,2,'division',NULL,NULL,'central',NULL,NULL,NULL,4,1,'2026-06-17 16:14:33','2026-06-17 16:14:33'),(12,6,'OPS-INTL','กองการต่างประเทศ',NULL,0.00,2,'division',NULL,NULL,'central',NULL,NULL,NULL,5,1,'2026-06-17 16:14:33','2026-06-17 16:14:33'),(13,6,'OPS-HRD','สถาบันพัฒนาบุคลากรกระทรวงยุติธรรม',NULL,0.00,2,'division',NULL,NULL,'central',NULL,NULL,NULL,6,1,'2026-06-17 16:14:33','2026-06-17 16:14:33'),(14,6,'OPS-LAW','กองกฎหมาย',NULL,0.00,2,'division',NULL,NULL,'central',NULL,NULL,NULL,7,1,'2026-06-17 16:14:33','2026-06-17 16:14:33'),(15,6,'OPS-CENTRAL','กองกลาง',NULL,0.00,2,'division',NULL,NULL,'central',NULL,NULL,NULL,8,1,'2026-06-17 16:14:33','2026-06-17 16:14:33'),(16,6,'OPS-MIN','สำนักงานรัฐมนตรี',NULL,0.00,2,'division',NULL,NULL,'central',NULL,NULL,NULL,9,1,'2026-06-17 16:14:33','2026-06-17 16:14:33'),(17,6,'OPS-AUDIT','กลุ่มตรวจสอบภายใน',NULL,0.00,2,'division',NULL,NULL,'central',NULL,NULL,NULL,10,1,'2026-06-17 16:14:33','2026-06-17 16:14:33'),(18,6,'OPS-INSP','สำนักผู้ตรวจราชการกระทรวงยุติธรรม',NULL,0.00,2,'division',NULL,NULL,'central',NULL,NULL,NULL,11,1,'2026-06-17 16:14:33','2026-06-17 16:14:33'),(19,6,'OPS-HR','กองบริหารทรัพยากรบุคคล',NULL,0.00,2,'division',NULL,NULL,'central',NULL,NULL,NULL,12,1,'2026-06-17 16:14:33','2026-06-17 16:14:33'),(20,6,'OPS-CONS','กองออกแบบและก่อสร้าง',NULL,0.00,2,'division',NULL,NULL,'central',NULL,NULL,NULL,13,1,'2026-06-17 16:14:33','2026-06-17 16:14:33'),(21,6,'OPS-ICT','ศูนย์เทคโนโลยีสารสนเทศและการสื่อสาร',NULL,0.00,2,'division',NULL,NULL,'central',NULL,NULL,NULL,14,1,'2026-06-17 16:14:33','2026-06-17 16:14:33'),(22,6,'OPS-FIN','กองบริหารการคลัง',NULL,0.00,2,'division',NULL,NULL,'central',NULL,NULL,NULL,15,1,'2026-06-17 16:14:33','2026-06-17 16:14:33'),(23,6,'OPS-PSDG','กลุ่มพัฒนาระบบบริหาร กระทรวงยุติธรรม',NULL,0.00,2,'division',NULL,NULL,'central',NULL,NULL,NULL,16,1,'2026-06-17 16:14:33','2026-06-17 16:14:33'),(24,6,'OPS-ACT','ศูนย์ปฏิบัติการต่อต้านการทุจริต กระทรวงยุติธรรม',NULL,0.00,2,'division',NULL,NULL,'central',NULL,NULL,NULL,17,1,'2026-06-17 16:14:33','2026-06-17 16:14:33'),(25,6,'OPS-INNO','กองพัฒนานวัตกรรมการยุติธรรม',NULL,0.00,2,'division',NULL,NULL,'central',NULL,NULL,NULL,18,1,'2026-06-17 16:14:33','2026-06-17 16:14:33'),(26,6,'OPS-REHAB','กลุ่มภารกิจพัฒนาพฤตินิสัย',NULL,0.00,2,'division',NULL,NULL,'central',NULL,NULL,NULL,19,1,'2026-06-17 16:14:33','2026-06-17 16:14:33'),(39,8,'OPS-STRAT-CENTRAL','กองยุทธศาสตร์และแผนงาน (บริหารส่วนกลาง)',NULL,0.00,3,'section',NULL,NULL,'central',NULL,NULL,NULL,1,1,'2026-06-17 16:14:33','2026-06-17 16:14:33'),(40,8,'OPS-STRAT-SBPAC','กองยุทธศาสตร์และแผนงาน ส่วนนโยบายและยุทธศาสตร์จังหวัดชายแดนภาคใต้',NULL,0.00,3,'section',NULL,NULL,'central',NULL,NULL,NULL,2,1,'2026-06-17 16:14:33','2026-06-17 16:14:33'),(41,22,'OPS-FIN-CENTRAL','กองบริหารการคลัง (ค่าใช้จ่ายส่วนกลาง)',NULL,0.00,3,'section',NULL,NULL,'central',NULL,NULL,NULL,1,1,'2026-06-17 16:14:33','2026-06-17 16:14:33'),(42,9,'PROV-RGN-N','สำนักงานยุติธรรมจังหวัด ภาคเหนือ',NULL,0.00,3,'division',NULL,NULL,'provincial',NULL,NULL,NULL,1,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(43,9,'PROV-RGN-NE','สำนักงานยุติธรรมจังหวัด ภาคตะวันออกเฉียงเหนือ',NULL,0.00,3,'division',NULL,NULL,'provincial',NULL,NULL,NULL,2,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(44,9,'PROV-RGN-C','สำนักงานยุติธรรมจังหวัด ภาคกลาง',NULL,0.00,3,'division',NULL,NULL,'provincial',NULL,NULL,NULL,3,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(45,9,'PROV-RGN-E','สำนักงานยุติธรรมจังหวัด ภาคตะวันออก',NULL,0.00,3,'division',NULL,NULL,'provincial',NULL,NULL,NULL,4,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(46,9,'PROV-RGN-W','สำนักงานยุติธรรมจังหวัด ภาคตะวันตก',NULL,0.00,3,'division',NULL,NULL,'provincial',NULL,NULL,NULL,5,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(47,9,'PROV-RGN-S','สำนักงานยุติธรรมจังหวัด ภาคใต้',NULL,0.00,3,'division',NULL,NULL,'provincial',NULL,NULL,NULL,6,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(49,42,'JP-50','สำนักงานยุติธรรมจังหวัดเชียงใหม่',NULL,0.00,4,'province','50',NULL,'provincial',NULL,NULL,NULL,1,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(50,42,'JP-57','สำนักงานยุติธรรมจังหวัดเชียงราย',NULL,0.00,4,'province','57',NULL,'provincial',NULL,NULL,NULL,2,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(51,42,'JP-55','สำนักงานยุติธรรมจังหวัดน่าน',NULL,0.00,4,'province','55',NULL,'provincial',NULL,NULL,NULL,3,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(52,42,'JP-56','สำนักงานยุติธรรมจังหวัดพะเยา',NULL,0.00,4,'province','56',NULL,'provincial',NULL,NULL,NULL,4,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(53,42,'JP-54','สำนักงานยุติธรรมจังหวัดแพร่',NULL,0.00,4,'province','54',NULL,'provincial',NULL,NULL,NULL,5,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(54,42,'JP-58','สำนักงานยุติธรรมจังหวัดแม่ฮ่องสอน',NULL,0.00,4,'province','58',NULL,'provincial',NULL,NULL,NULL,6,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(55,42,'JP-52','สำนักงานยุติธรรมจังหวัดลำปาง',NULL,0.00,4,'province','52',NULL,'provincial',NULL,NULL,NULL,7,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(56,42,'JP-51','สำนักงานยุติธรรมจังหวัดลำพูน',NULL,0.00,4,'province','51',NULL,'provincial',NULL,NULL,NULL,8,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(57,42,'JP-53','สำนักงานยุติธรรมจังหวัดอุตรดิตถ์',NULL,0.00,4,'province','53',NULL,'provincial',NULL,NULL,NULL,9,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(64,43,'JP-46','สำนักงานยุติธรรมจังหวัดกาฬสินธุ์',NULL,0.00,4,'province','46',NULL,'provincial',NULL,NULL,NULL,1,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(65,43,'JP-40','สำนักงานยุติธรรมจังหวัดขอนแก่น',NULL,0.00,4,'province','40',NULL,'provincial',NULL,NULL,NULL,2,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(66,43,'JP-36','สำนักงานยุติธรรมจังหวัดชัยภูมิ',NULL,0.00,4,'province','36',NULL,'provincial',NULL,NULL,NULL,3,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(67,43,'JP-48','สำนักงานยุติธรรมจังหวัดนครพนม',NULL,0.00,4,'province','48',NULL,'provincial',NULL,NULL,NULL,4,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(68,43,'JP-30','สำนักงานยุติธรรมจังหวัดนครราชสีมา',NULL,0.00,4,'province','30',NULL,'provincial',NULL,NULL,NULL,5,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(69,43,'JP-38','สำนักงานยุติธรรมจังหวัดบึงกาฬ',NULL,0.00,4,'province','38',NULL,'provincial',NULL,NULL,NULL,6,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(70,43,'JP-31','สำนักงานยุติธรรมจังหวัดบุรีรัมย์',NULL,0.00,4,'province','31',NULL,'provincial',NULL,NULL,NULL,7,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(71,43,'JP-44','สำนักงานยุติธรรมจังหวัดมหาสารคาม',NULL,0.00,4,'province','44',NULL,'provincial',NULL,NULL,NULL,8,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(72,43,'JP-49','สำนักงานยุติธรรมจังหวัดมุกดาหาร',NULL,0.00,4,'province','49',NULL,'provincial',NULL,NULL,NULL,9,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(73,43,'JP-35','สำนักงานยุติธรรมจังหวัดยโสธร',NULL,0.00,4,'province','35',NULL,'provincial',NULL,NULL,NULL,10,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(74,43,'JP-45','สำนักงานยุติธรรมจังหวัดร้อยเอ็ด',NULL,0.00,4,'province','45',NULL,'provincial',NULL,NULL,NULL,11,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(75,43,'JP-42','สำนักงานยุติธรรมจังหวัดเลย',NULL,0.00,4,'province','42',NULL,'provincial',NULL,NULL,NULL,12,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(76,43,'JP-33','สำนักงานยุติธรรมจังหวัดศรีสะเกษ',NULL,0.00,4,'province','33',NULL,'provincial',NULL,NULL,NULL,13,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(77,43,'JP-47','สำนักงานยุติธรรมจังหวัดสกลนคร',NULL,0.00,4,'province','47',NULL,'provincial',NULL,NULL,NULL,14,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(78,43,'JP-32','สำนักงานยุติธรรมจังหวัดสุรินทร์',NULL,0.00,4,'province','32',NULL,'provincial',NULL,NULL,NULL,15,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(79,43,'JP-43','สำนักงานยุติธรรมจังหวัดหนองคาย',NULL,0.00,4,'province','43',NULL,'provincial',NULL,NULL,NULL,16,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(80,43,'JP-39','สำนักงานยุติธรรมจังหวัดหนองบัวลำภู',NULL,0.00,4,'province','39',NULL,'provincial',NULL,NULL,NULL,17,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(81,43,'JP-37','สำนักงานยุติธรรมจังหวัดอำนาจเจริญ',NULL,0.00,4,'province','37',NULL,'provincial',NULL,NULL,NULL,18,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(82,43,'JP-41','สำนักงานยุติธรรมจังหวัดอุดรธานี',NULL,0.00,4,'province','41',NULL,'provincial',NULL,NULL,NULL,19,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(83,43,'JP-34','สำนักงานยุติธรรมจังหวัดอุบลราชธานี',NULL,0.00,4,'province','34',NULL,'provincial',NULL,NULL,NULL,20,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(95,44,'JP-62','สำนักงานยุติธรรมจังหวัดกำแพงเพชร',NULL,0.00,4,'province','62',NULL,'provincial',NULL,NULL,NULL,1,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(96,44,'JP-18','สำนักงานยุติธรรมจังหวัดชัยนาท',NULL,0.00,4,'province','18',NULL,'provincial',NULL,NULL,NULL,2,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(97,44,'JP-26','สำนักงานยุติธรรมจังหวัดนครนายก',NULL,0.00,4,'province','26',NULL,'provincial',NULL,NULL,NULL,3,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(98,44,'JP-73','สำนักงานยุติธรรมจังหวัดนครปฐม',NULL,0.00,4,'province','73',NULL,'provincial',NULL,NULL,NULL,4,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(99,44,'JP-60','สำนักงานยุติธรรมจังหวัดนครสวรรค์',NULL,0.00,4,'province','60',NULL,'provincial',NULL,NULL,NULL,5,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(100,44,'JP-12','สำนักงานยุติธรรมจังหวัดนนทบุรี',NULL,0.00,4,'province','12',NULL,'provincial',NULL,NULL,NULL,6,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(101,44,'JP-13','สำนักงานยุติธรรมจังหวัดปทุมธานี',NULL,0.00,4,'province','13',NULL,'provincial',NULL,NULL,NULL,7,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(102,44,'JP-14','สำนักงานยุติธรรมจังหวัดพระนครศรีอยุธยา',NULL,0.00,4,'province','14',NULL,'provincial',NULL,NULL,NULL,8,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(103,44,'JP-66','สำนักงานยุติธรรมจังหวัดพิจิตร',NULL,0.00,4,'province','66',NULL,'provincial',NULL,NULL,NULL,9,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(104,44,'JP-65','สำนักงานยุติธรรมจังหวัดพิษณุโลก',NULL,0.00,4,'province','65',NULL,'provincial',NULL,NULL,NULL,10,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(105,44,'JP-67','สำนักงานยุติธรรมจังหวัดเพชรบูรณ์',NULL,0.00,4,'province','67',NULL,'provincial',NULL,NULL,NULL,11,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(106,44,'JP-16','สำนักงานยุติธรรมจังหวัดลพบุรี',NULL,0.00,4,'province','16',NULL,'provincial',NULL,NULL,NULL,12,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(107,44,'JP-11','สำนักงานยุติธรรมจังหวัดสมุทรปราการ',NULL,0.00,4,'province','11',NULL,'provincial',NULL,NULL,NULL,13,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(108,44,'JP-75','สำนักงานยุติธรรมจังหวัดสมุทรสงคราม',NULL,0.00,4,'province','75',NULL,'provincial',NULL,NULL,NULL,14,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(109,44,'JP-74','สำนักงานยุติธรรมจังหวัดสมุทรสาคร',NULL,0.00,4,'province','74',NULL,'provincial',NULL,NULL,NULL,15,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(110,44,'JP-19','สำนักงานยุติธรรมจังหวัดสระบุรี',NULL,0.00,4,'province','19',NULL,'provincial',NULL,NULL,NULL,16,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(111,44,'JP-17','สำนักงานยุติธรรมจังหวัดสิงห์บุรี',NULL,0.00,4,'province','17',NULL,'provincial',NULL,NULL,NULL,17,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(112,44,'JP-64','สำนักงานยุติธรรมจังหวัดสุโขทัย',NULL,0.00,4,'province','64',NULL,'provincial',NULL,NULL,NULL,18,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(113,44,'JP-72','สำนักงานยุติธรรมจังหวัดสุพรรณบุรี',NULL,0.00,4,'province','72',NULL,'provincial',NULL,NULL,NULL,19,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(114,44,'JP-15','สำนักงานยุติธรรมจังหวัดอ่างทอง',NULL,0.00,4,'province','15',NULL,'provincial',NULL,NULL,NULL,20,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(115,44,'JP-61','สำนักงานยุติธรรมจังหวัดอุทัยธานี',NULL,0.00,4,'province','61',NULL,'provincial',NULL,NULL,NULL,21,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(126,45,'JP-22','สำนักงานยุติธรรมจังหวัดจันทบุรี',NULL,0.00,4,'province','22',NULL,'provincial',NULL,NULL,NULL,1,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(127,45,'JP-24','สำนักงานยุติธรรมจังหวัดฉะเชิงเทรา',NULL,0.00,4,'province','24',NULL,'provincial',NULL,NULL,NULL,2,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(128,45,'JP-20','สำนักงานยุติธรรมจังหวัดชลบุรี',NULL,0.00,4,'province','20',NULL,'provincial',NULL,NULL,NULL,3,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(129,45,'JP-23','สำนักงานยุติธรรมจังหวัดตราด',NULL,0.00,4,'province','23',NULL,'provincial',NULL,NULL,NULL,4,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(130,45,'JP-25','สำนักงานยุติธรรมจังหวัดปราจีนบุรี',NULL,0.00,4,'province','25',NULL,'provincial',NULL,NULL,NULL,5,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(131,45,'JP-21','สำนักงานยุติธรรมจังหวัดระยอง',NULL,0.00,4,'province','21',NULL,'provincial',NULL,NULL,NULL,6,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(132,45,'JP-27','สำนักงานยุติธรรมจังหวัดสระแก้ว',NULL,0.00,4,'province','27',NULL,'provincial',NULL,NULL,NULL,7,1,'2026-06-17 21:36:08','2026-06-17 21:36:08'),(133,46,'JP-71','สำนักงานยุติธรรมจังหวัดกาญจนบุรี',NULL,0.00,4,'province','71',NULL,'provincial',NULL,NULL,NULL,1,1,'2026-06-17 21:36:09','2026-06-17 21:36:09'),(134,46,'JP-63','สำนักงานยุติธรรมจังหวัดตาก',NULL,0.00,4,'province','63',NULL,'provincial',NULL,NULL,NULL,2,1,'2026-06-17 21:36:09','2026-06-17 21:36:09'),(135,46,'JP-77','สำนักงานยุติธรรมจังหวัดประจวบคีรีขันธ์',NULL,0.00,4,'province','77',NULL,'provincial',NULL,NULL,NULL,3,1,'2026-06-17 21:36:09','2026-06-17 21:36:09'),(136,46,'JP-76','สำนักงานยุติธรรมจังหวัดเพชรบุรี',NULL,0.00,4,'province','76',NULL,'provincial',NULL,NULL,NULL,4,1,'2026-06-17 21:36:09','2026-06-17 21:36:09'),(137,46,'JP-70','สำนักงานยุติธรรมจังหวัดราชบุรี',NULL,0.00,4,'province','70',NULL,'provincial',NULL,NULL,NULL,5,1,'2026-06-17 21:36:09','2026-06-17 21:36:09'),(140,47,'JP-81','สำนักงานยุติธรรมจังหวัดกระบี่',NULL,0.00,4,'province','81',NULL,'provincial',NULL,NULL,NULL,1,1,'2026-06-17 21:36:09','2026-06-17 21:36:09'),(141,47,'JP-86','สำนักงานยุติธรรมจังหวัดชุมพร',NULL,0.00,4,'province','86',NULL,'provincial',NULL,NULL,NULL,2,1,'2026-06-17 21:36:09','2026-06-17 21:36:09'),(142,47,'JP-92','สำนักงานยุติธรรมจังหวัดตรัง',NULL,0.00,4,'province','92',NULL,'provincial',NULL,NULL,NULL,3,1,'2026-06-17 21:36:09','2026-06-17 21:36:09'),(143,47,'JP-80','สำนักงานยุติธรรมจังหวัดนครศรีธรรมราช',NULL,0.00,4,'province','80',NULL,'provincial',NULL,NULL,NULL,4,1,'2026-06-17 21:36:09','2026-06-17 21:36:09'),(144,47,'JP-96','สำนักงานยุติธรรมจังหวัดนราธิวาส',NULL,0.00,4,'province','96',NULL,'provincial',NULL,NULL,NULL,5,1,'2026-06-17 21:36:09','2026-06-17 21:36:09'),(145,47,'JP-94','สำนักงานยุติธรรมจังหวัดปัตตานี',NULL,0.00,4,'province','94',NULL,'provincial',NULL,NULL,NULL,6,1,'2026-06-17 21:36:09','2026-06-17 21:36:09'),(146,47,'JP-82','สำนักงานยุติธรรมจังหวัดพังงา',NULL,0.00,4,'province','82',NULL,'provincial',NULL,NULL,NULL,7,1,'2026-06-17 21:36:09','2026-06-17 21:36:09'),(147,47,'JP-93','สำนักงานยุติธรรมจังหวัดพัทลุง',NULL,0.00,4,'province','93',NULL,'provincial',NULL,NULL,NULL,8,1,'2026-06-17 21:36:09','2026-06-17 21:36:09'),(148,47,'JP-83','สำนักงานยุติธรรมจังหวัดภูเก็ต',NULL,0.00,4,'province','83',NULL,'provincial',NULL,NULL,NULL,9,1,'2026-06-17 21:36:09','2026-06-17 21:36:09'),(149,47,'JP-95','สำนักงานยุติธรรมจังหวัดยะลา',NULL,0.00,4,'province','95',NULL,'provincial',NULL,NULL,NULL,10,1,'2026-06-17 21:36:09','2026-06-17 21:36:09'),(150,47,'JP-85','สำนักงานยุติธรรมจังหวัดระนอง',NULL,0.00,4,'province','85',NULL,'provincial',NULL,NULL,NULL,11,1,'2026-06-17 21:36:09','2026-06-17 21:36:09'),(151,47,'JP-90','สำนักงานยุติธรรมจังหวัดสงขลา',NULL,0.00,4,'province','90',NULL,'provincial',NULL,NULL,NULL,12,1,'2026-06-17 21:36:09','2026-06-17 21:36:09'),(152,47,'JP-91','สำนักงานยุติธรรมจังหวัดสตูล',NULL,0.00,4,'province','91',NULL,'provincial',NULL,NULL,NULL,13,1,'2026-06-17 21:36:09','2026-06-17 21:36:09'),(153,47,'JP-84','สำนักงานยุติธรรมจังหวัดสุราษฎร์ธานี',NULL,0.00,4,'province','84',NULL,'provincial',NULL,NULL,NULL,14,1,'2026-06-17 21:36:09','2026-06-17 21:36:09'),(155,70,'JP-3104','สำนักงานยุติธรรมจังหวัดบุรีรัมย์ สาขานางรอง',NULL,0.00,5,'office','31','3104','provincial',NULL,NULL,NULL,1,1,'2026-06-17 21:36:09','2026-08-09 09:00:59'),(156,50,'JP-5704','สำนักงานยุติธรรมจังหวัดเชียงราย สาขาเทิง',NULL,0.00,5,'office','57','5704','provincial',NULL,NULL,NULL,2,1,'2026-06-17 21:36:09','2026-08-09 09:00:59'),(157,149,'JP-9502','สำนักงานยุติธรรมจังหวัดยะลา สาขาเบตง',NULL,0.00,5,'office','95','9502','provincial',NULL,NULL,NULL,3,1,'2026-06-17 21:36:09','2026-08-09 09:00:59'),(158,105,'JP-6703','สำนักงานยุติธรรมจังหวัดเพชรบูรณ์ สาขาหล่มสัก',NULL,0.00,5,'office','67','6703','provincial',NULL,NULL,NULL,4,1,'2026-06-17 21:36:09','2026-08-09 09:00:59'),(159,133,'JP-7107','สำนักงานยุติธรรมจังหวัดกาญจนบุรี สาขาทองผาภูมิ',NULL,0.00,5,'office','71','7107','provincial',NULL,NULL,NULL,5,1,'2026-06-17 21:36:09','2026-08-09 09:00:59');
/*!40000 ALTER TABLE `organizations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `permissions`
--

DROP TABLE IF EXISTS `permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `permissions` (
  `id` int NOT NULL AUTO_INCREMENT,
  `code` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'เช่น budget.edit, request.approve',
  `name_th` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `resource` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'กลุ่ม: budget/request/disbursement/org/user/role/report',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_permissions_code` (`code`),
  KEY `idx_permissions_resource` (`resource`)
) ENGINE=InnoDB AUTO_INCREMENT=19 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='สิทธิ์รายข้อ';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `permissions`
--

LOCK TABLES `permissions` WRITE;
/*!40000 ALTER TABLE `permissions` DISABLE KEYS */;
INSERT INTO `permissions` VALUES (1,'budget.view','ดูข้อมูลงบประมาณ','budget','2026-06-17 15:04:18'),(2,'budget.create','สร้างข้อมูลงบประมาณ','budget','2026-06-17 15:04:18'),(3,'budget.edit','แก้ไขข้อมูลงบประมาณ','budget','2026-06-17 15:04:18'),(4,'budget.delete','ลบข้อมูลงบประมาณ','budget','2026-06-17 15:04:18'),(5,'request.view','ดูคำขอ','request','2026-06-17 15:04:18'),(6,'request.create','สร้างคำขอ','request','2026-06-17 15:04:18'),(7,'request.submit','ส่งคำขอ','request','2026-06-17 15:04:18'),(8,'request.approve','อนุมัติคำขอ','request','2026-06-17 15:04:18'),(9,'request.reject','ไม่อนุมัติคำขอ','request','2026-06-17 15:04:18'),(10,'disbursement.view','ดูข้อมูลการเบิกจ่าย','disbursement','2026-06-17 15:04:18'),(11,'disbursement.record','บันทึกการเบิกจ่าย','disbursement','2026-06-17 15:04:18'),(12,'org.view','ดูข้อมูลหน่วยงาน','org','2026-06-17 15:04:18'),(13,'org.manage','จัดการหน่วยงาน','org','2026-06-17 15:04:18'),(14,'user.manage','จัดการผู้ใช้และการมอบบทบาท','user','2026-06-17 15:04:18'),(15,'role.manage','จัดการบทบาทและสิทธิ์','role','2026-06-17 15:04:18'),(16,'masterdata.manage','จัดการข้อมูลหลัก','masterdata','2026-06-17 15:04:18'),(17,'report.view','ดูรายงาน','report','2026-06-17 15:04:18');
/*!40000 ALTER TABLE `permissions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `personnel_allowances`
--

DROP TABLE IF EXISTS `personnel_allowances`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personnel_allowances` (
  `id` int NOT NULL AUTO_INCREMENT,
  `person_id` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'รหัสบุคคลจากระบบ HR — VARCHAR อิสระ ไม่ FK (ไม่มีตารางบุคลากรในระบบนี้)',
  `position_id` int NOT NULL COMMENT 'FK: positions.id — ตำแหน่งที่ผูกการรับนี้',
  `allowance_type_id` int NOT NULL COMMENT 'FK: allowance_types.id',
  `amount` decimal(12,2) NOT NULL COMMENT 'ยอดที่รับจริงรายเดือน',
  `effective_from` date NOT NULL COMMENT 'วันเริ่มรับ',
  `effective_to` date DEFAULT NULL COMMENT 'NULL = ยังรับอยู่',
  `doc_no` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'เลขที่คำสั่ง',
  `doc_date` date DEFAULT NULL COMMENT 'วันที่คำสั่ง',
  `is_active` tinyint(1) DEFAULT '1',
  `deleted_at` timestamp NULL DEFAULT NULL COMMENT 'Soft delete',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` int DEFAULT NULL COMMENT 'ผู้สร้าง',
  `updated_by` int DEFAULT NULL COMMENT 'ผู้แก้ไขล่าสุด',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_personnel_allowances` (`person_id`,`position_id`,`allowance_type_id`,`effective_from`),
  KEY `idx_personnel_allowances_position` (`position_id`,`allowance_type_id`),
  KEY `idx_personnel_allowances_effective` (`effective_from`,`effective_to`),
  KEY `idx_personnel_allowances_deleted` (`deleted_at`),
  KEY `fk_personnel_allowances_type` (`allowance_type_id`),
  CONSTRAINT `fk_personnel_allowances_position` FOREIGN KEY (`position_id`) REFERENCES `positions` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_personnel_allowances_type` FOREIGN KEY (`allowance_type_id`) REFERENCES `allowance_types` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='การรับจริงเงินเพิ่มรายคน — ใช้ตอนเบิกจ่าย (สิทธิ์อยู่ที่ position_allowances)';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `personnel_allowances`
--

LOCK TABLES `personnel_allowances` WRITE;
/*!40000 ALTER TABLE `personnel_allowances` DISABLE KEYS */;
/*!40000 ALTER TABLE `personnel_allowances` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `personnel_assignments`
--

DROP TABLE IF EXISTS `personnel_assignments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personnel_assignments` (
  `id` int NOT NULL AUTO_INCREMENT,
  `person_id` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'รหัสบุคคลจากระบบ HR — VARCHAR อิสระ ไม่ FK',
  `position_id` int NOT NULL COMMENT 'FK: positions.id — เจ้าของตำแหน่ง (งบอยู่ต้นสังกัด)',
  `serving_organization_id` int NOT NULL COMMENT 'FK: organizations.id — หน่วยที่ไปช่วย (รายงานอย่างเดียว ห้าม GROUP BY ยอดงบ)',
  `effective_from` date NOT NULL COMMENT 'วันเริ่มไปช่วย',
  `effective_to` date DEFAULT NULL COMMENT 'NULL = ยังไปช่วยอยู่',
  `doc_no` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'เลขที่คำสั่งช่วยราชการ',
  `doc_date` date DEFAULT NULL COMMENT 'วันที่คำสั่ง',
  `is_active` tinyint(1) DEFAULT '1',
  `deleted_at` timestamp NULL DEFAULT NULL COMMENT 'Soft delete',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` int DEFAULT NULL COMMENT 'ผู้สร้าง',
  `updated_by` int DEFAULT NULL COMMENT 'ผู้แก้ไขล่าสุด',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_personnel_assignments` (`person_id`,`position_id`,`effective_from`),
  KEY `idx_personnel_assignments_serving` (`serving_organization_id`,`effective_from`),
  KEY `idx_personnel_assignments_position` (`position_id`),
  KEY `idx_personnel_assignments_deleted` (`deleted_at`),
  CONSTRAINT `fk_personnel_assignments_position` FOREIGN KEY (`position_id`) REFERENCES `positions` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_personnel_assignments_serving_organization` FOREIGN KEY (`serving_organization_id`) REFERENCES `organizations` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='ไปช่วยราชการ — งบอยู่ต้นสังกัด รายงานแยกผ่าน serving_organization_id';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `personnel_assignments`
--

LOCK TABLES `personnel_assignments` WRITE;
/*!40000 ALTER TABLE `personnel_assignments` DISABLE KEYS */;
/*!40000 ALTER TABLE `personnel_assignments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `personnel_budget_policies`
--

DROP TABLE IF EXISTS `personnel_budget_policies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personnel_budget_policies` (
  `id` int NOT NULL AUTO_INCREMENT,
  `fiscal_year_id` int NOT NULL COMMENT 'FK: fiscal_years.id — หนึ่งแถวต่อปีงบ',
  `vacancy_rule` enum('transfer_request','eligibility_list','ready_to_fill') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'เกณฑ์อัตราว่างที่นับในงบปีนี้ — ตรงกับ vacancy_recruitment.type · NULL=ยังไม่กำหนด',
  `calc_mode` enum('snapshot','prorate') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'prorate' COMMENT 'prorate=หลัก (months_counted รายตำแหน่ง) · snapshot=บังคับ 12 เดือน',
  `buffer_percent` decimal(5,2) DEFAULT NULL COMMENT 'ช่องปรับ % สำหรับก้อน actuals เช่น ค่าเช่าบ้าน',
  `reference_date` date DEFAULT NULL COMMENT 'วันอ้างอิงสภาพอัตรา/ผู้รับ ณ วันตั้งงบ',
  `is_active` tinyint(1) DEFAULT '1',
  `deleted_at` timestamp NULL DEFAULT NULL COMMENT 'Soft delete',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` int DEFAULT NULL COMMENT 'ผู้สร้าง',
  `updated_by` int DEFAULT NULL COMMENT 'ผู้แก้ไขล่าสุด',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_personnel_budget_policy` (`fiscal_year_id`),
  KEY `idx_personnel_budget_policy_deleted` (`deleted_at`),
  CONSTRAINT `fk_personnel_budget_policy_fiscal_year` FOREIGN KEY (`fiscal_year_id`) REFERENCES `fiscal_years` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='นโยบายการคำนวณงบบุคลากรรายปีงบ — calc_mode/vacancy_rule/buffer ตั้งค่าได้';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `personnel_budget_policies`
--

LOCK TABLES `personnel_budget_policies` WRITE;
/*!40000 ALTER TABLE `personnel_budget_policies` DISABLE KEYS */;
INSERT INTO `personnel_budget_policies` VALUES (1,4,NULL,'prorate',NULL,'2025-10-01',1,NULL,'2026-08-15 08:10:20','2026-08-15 08:10:20',NULL,NULL);
/*!40000 ALTER TABLE `personnel_budget_policies` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `plans`
--

DROP TABLE IF EXISTS `plans`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `plans` (
  `id` int NOT NULL AUTO_INCREMENT,
  `budget_type_id` int DEFAULT NULL,
  `code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name_th` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name_en` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `fiscal_year` int DEFAULT '2568',
  `sort_order` int DEFAULT '0',
  `is_active` tinyint(1) DEFAULT '1',
  `deleted_at` timestamp NULL DEFAULT NULL COMMENT 'Soft delete',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` int DEFAULT NULL COMMENT 'ผู้สร้าง',
  `updated_by` int DEFAULT NULL COMMENT 'ผู้แก้ไขล่าสุด',
  PRIMARY KEY (`id`),
  KEY `idx_budget_type` (`budget_type_id`),
  KEY `idx_fiscal_year` (`fiscal_year`),
  KEY `idx_plans_deleted` (`deleted_at`),
  CONSTRAINT `plans_ibfk_1` FOREIGN KEY (`budget_type_id`) REFERENCES `budget_types` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=23 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='แผนงาน';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `plans`
--

LOCK TABLES `plans` WRITE;
/*!40000 ALTER TABLE `plans` DISABLE KEYS */;
INSERT INTO `plans` VALUES (15,1,'PL-e0bded','แผนงานบุคลากรภาครัฐ',NULL,NULL,2569,0,1,NULL,'2026-01-01 07:47:26','2026-01-01 07:47:26',NULL,NULL),(16,2,'PL-c7fc87','แผนงานพื้นฐานด้านการปรับสมดุลและพัฒนาระบบการบริหารจัดการรัฐ',NULL,NULL,2569,0,1,NULL,'2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL),(17,2,'PL-8297c2','แผนงานยุทธศาสตร์ป้องกันและแก้ไขปัญหาที่มีผลกระทบต่อความมั่นคง',NULL,NULL,2569,0,1,NULL,'2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL),(18,2,'PL-65200c','แผนงานยุทธศาสตร์พัฒนากฎหมายและกระบวนการยุติธรรม',NULL,NULL,2569,0,1,NULL,'2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL),(19,2,'PL-d5812d','แผนงานบูรณาการสร้างรายได้จากการท่องเที่ยว',NULL,NULL,2569,0,1,NULL,'2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL),(20,3,'PL-2cdb9b','แผนงานบูรณารัฐบาลดิจิทัล',NULL,NULL,2569,0,1,NULL,'2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL),(21,3,'PL-efdc14','แผนงานบูรณาการต่อต้านการทุจริตและประพฤติมิชอบ',NULL,NULL,2569,0,1,NULL,'2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL),(22,NULL,'E2E-4j1kee','แผนทดสอบ 4j1kee','','',2569,0,1,NULL,'2026-08-22 15:23:13','2026-08-22 15:23:13',NULL,NULL);
/*!40000 ALTER TABLE `plans` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `position_allowances`
--

DROP TABLE IF EXISTS `position_allowances`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `position_allowances` (
  `id` int NOT NULL AUTO_INCREMENT,
  `position_id` int NOT NULL COMMENT 'FK: positions.id',
  `allowance_type_id` int NOT NULL COMMENT 'FK: allowance_types.id',
  `effective_from` date NOT NULL COMMENT 'วันเริ่มมีสิทธิ์',
  `effective_to` date DEFAULT NULL COMMENT 'NULL = มีสิทธิ์ถึงปัจจุบัน',
  `doc_no` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'เลขที่คำสั่งที่ให้สิทธิ์',
  `is_active` tinyint(1) DEFAULT '1',
  `deleted_at` timestamp NULL DEFAULT NULL COMMENT 'Soft delete',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` int DEFAULT NULL COMMENT 'ผู้สร้าง',
  `updated_by` int DEFAULT NULL COMMENT 'ผู้แก้ไขล่าสุด',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_position_allowances` (`position_id`,`allowance_type_id`,`effective_from`),
  KEY `idx_position_allowances_type` (`allowance_type_id`),
  KEY `idx_position_allowances_deleted` (`deleted_at`),
  CONSTRAINT `fk_position_allowances_position` FOREIGN KEY (`position_id`) REFERENCES `positions` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_position_allowances_type` FOREIGN KEY (`allowance_type_id`) REFERENCES `allowance_types` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='สิทธิ์เงินเพิ่มระดับตำแหน่ง — ใช้ตอนตั้งงบ (การรับจริงอยู่ที่ personnel_allowances)';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `position_allowances`
--

LOCK TABLES `position_allowances` WRITE;
/*!40000 ALTER TABLE `position_allowances` DISABLE KEYS */;
/*!40000 ALTER TABLE `position_allowances` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `position_versions`
--

DROP TABLE IF EXISTS `position_versions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `position_versions` (
  `id` int NOT NULL AUTO_INCREMENT,
  `position_id` int NOT NULL COMMENT 'FK: positions.id',
  `effective_from` date NOT NULL COMMENT 'วันเริ่มมีผลของเวอร์ชันนี้',
  `effective_to` date DEFAULT NULL COMMENT 'NULL = มีผลถึงปัจจุบัน',
  `pos_no` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'เลขที่ตำแหน่ง — versioned แก้กับดักระบบเดิม',
  `organization_id` int NOT NULL COMMENT 'FK: organizations.id — เจ้าของงบ (ต้นสังกัด) เสมอ',
  `level_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'ระดับตำแหน่ง เช่น ชำนาญการพิเศษ',
  `line_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'สายงาน',
  `base_salary` decimal(12,2) NOT NULL DEFAULT '0.00' COMMENT 'เงินเดือนของเวอร์ชันนี้',
  `salary_basis` enum('actual','estimated') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'estimated' COMMENT 'actual=เลื่อนเสร็จแล้ว · estimated=ประมาณการ — ความน่าเชื่อถือของ base_salary',
  `salary_pre_raise` decimal(12,2) DEFAULT NULL COMMENT 'เงินเดือนก่อนเลื่อน — เก็บไว้เทียบตอนตัวเลขจริงมา',
  `occupancy` enum('occupied','vacant_funded','vacant_unfunded') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'occupied' COMMENT 'มีคนครอง · ว่างมีเงิน · ว่างไม่มีเงิน',
  `lifecycle` enum('active','abolished') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active' COMMENT 'สถานะอัตรา — แยกจาก occupancy อย่ายัดรวม (กับดัก pos_status ของระบบเดิม)',
  `months_counted` tinyint NOT NULL DEFAULT '12' COMMENT '1..12 — prorate รายตำแหน่ง',
  `approval_status` enum('approved','requested') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'approved' COMMENT 'คำขอที่ยังไม่อนุมัติไม่รวมยอดหลัก — query กรอง approved เป็น default',
  `order_doc_no` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'เลขที่คำสั่งที่ทำให้เกิดเวอร์ชันนี้',
  `order_doc_date` date DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT '1',
  `deleted_at` timestamp NULL DEFAULT NULL COMMENT 'Soft delete',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` int DEFAULT NULL COMMENT 'ผู้สร้าง',
  `updated_by` int DEFAULT NULL COMMENT 'ผู้แก้ไขล่าสุด',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_position_versions_pos_from` (`position_id`,`effective_from`),
  KEY `idx_position_versions_org` (`organization_id`,`effective_from`),
  KEY `idx_position_versions_level` (`level_code`),
  KEY `idx_position_versions_occupancy` (`occupancy`),
  KEY `idx_position_versions_deleted` (`deleted_at`),
  CONSTRAINT `fk_position_versions_organization` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_position_versions_position` FOREIGN KEY (`position_id`) REFERENCES `positions` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_position_versions_months` CHECK ((`months_counted` between 1 and 12))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='สภาพอัตรารายช่วงเวลา — แหล่งความจริง temporal (ตัวตนอยู่ที่ positions)';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `position_versions`
--

LOCK TABLES `position_versions` WRITE;
/*!40000 ALTER TABLE `position_versions` DISABLE KEYS */;
/*!40000 ALTER TABLE `position_versions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `positions`
--

DROP TABLE IF EXISTS `positions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `positions` (
  `id` int NOT NULL AUTO_INCREMENT,
  `pay_no` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'เลขถือจ่าย — รหัสอ้างอิงอัตราที่ไม่เปลี่ยน',
  `employee_category` enum('civil_servant','government_employee','permanent_employee') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'ข้าราชการ · พนักงานราชการ · ลูกจ้างประจำ (3 ค่า ห้ามเพิ่ม)',
  `created_doc_no` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'เลขที่คำสั่งที่ตั้งอัตรา',
  `is_active` tinyint(1) DEFAULT '1',
  `deleted_at` timestamp NULL DEFAULT NULL COMMENT 'Soft delete',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` int DEFAULT NULL COMMENT 'ผู้สร้าง',
  `updated_by` int DEFAULT NULL COMMENT 'ผู้แก้ไขล่าสุด',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_positions_pay_no` (`pay_no`),
  KEY `idx_positions_category` (`employee_category`),
  KEY `idx_positions_deleted` (`deleted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='อัตรากำลัง — ตัวตนของอัตราที่ไม่เปลี่ยน (ทุกอย่างที่เปลี่ยนอยู่ใน position_versions)';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `positions`
--

LOCK TABLES `positions` WRITE;
/*!40000 ALTER TABLE `positions` DISABLE KEYS */;
/*!40000 ALTER TABLE `positions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `projects`
--

DROP TABLE IF EXISTS `projects`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `projects` (
  `id` int NOT NULL AUTO_INCREMENT,
  `plan_id` int DEFAULT NULL,
  `parent_id` int DEFAULT NULL COMMENT 'FK: projects.id (Parent Project)',
  `code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name_th` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name_en` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `project_type` enum('output','project') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'output' COMMENT 'ประเภท: ผลผลิต หรือ โครงการ',
  `fiscal_year` int DEFAULT '2568',
  `sort_order` int DEFAULT '0',
  `is_active` tinyint(1) DEFAULT '1',
  `deleted_at` timestamp NULL DEFAULT NULL COMMENT 'Soft delete',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` int DEFAULT NULL COMMENT 'ผู้สร้าง',
  `updated_by` int DEFAULT NULL COMMENT 'ผู้แก้ไขล่าสุด',
  `level` int DEFAULT '0' COMMENT 'Level: 0=Root, 1=Sub, 2=Sub-Sub',
  PRIMARY KEY (`id`),
  KEY `idx_plan` (`plan_id`),
  KEY `idx_fiscal_year` (`fiscal_year`),
  KEY `idx_projects_deleted` (`deleted_at`),
  KEY `idx_projects_parent` (`parent_id`),
  KEY `idx_projects_level` (`level`),
  CONSTRAINT `projects_ibfk_1` FOREIGN KEY (`plan_id`) REFERENCES `plans` (`id`) ON DELETE SET NULL,
  CONSTRAINT `projects_ibfk_parent` FOREIGN KEY (`parent_id`) REFERENCES `projects` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB AUTO_INCREMENT=33 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='ผลผลิต/โครงการ';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `projects`
--

LOCK TABLES `projects` WRITE;
/*!40000 ALTER TABLE `projects` DISABLE KEYS */;
INSERT INTO `projects` VALUES (21,15,NULL,'PJ-c7c4d0','รายการค่าใช้จ่ายบุคลากรภาครัฐ',NULL,NULL,'output',2569,0,1,NULL,'2026-01-01 07:47:26','2026-01-01 07:47:26',NULL,NULL,0),(22,16,NULL,'PJ-7e69d3','สนับสนุนการบริหารจัดการหน่วยงานในสังกัดและให้บริการแก่ประชาชนในด้านงานยุติธรรม',NULL,NULL,'output',2569,0,1,NULL,'2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,0),(23,17,NULL,'PJ-24fb9f','โครงการอำนวยความยุติธรรรมของกระทรวงยุติธรรมที่สอดคล้องกับวิถีชีวิตของประชาชนในพื้นที่จังหวัดชายแดนภาคใต้',NULL,NULL,'output',2569,0,1,NULL,'2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,0),(24,18,NULL,'PJ-e0440f','โครงการพัฒนาและส่งเสริมให้ประชาชนเข้าถึงความเป็นธรรม',NULL,NULL,'output',2569,0,1,NULL,'2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,0),(25,18,NULL,'PJ-8c4ae6','โครงการพัฒนากฎหมายกระทรวงยุติธรรม',NULL,NULL,'output',2569,0,1,NULL,'2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,0),(26,18,NULL,'PJ-33a6b7','โครงการส่งเสริม สนับสนุน และบูรณาการประสานความร่วมมือกับภาคีเครือข่ายเพื่อขับเคลื่อนงานยุติธรรม',NULL,NULL,'output',2569,0,1,NULL,'2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,0),(27,19,NULL,'PJ-563171','โครงการส่งเสริมความปลอดภัยด้านการท่องเที่ยว',NULL,NULL,'output',2569,0,1,NULL,'2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,0),(28,20,NULL,'PJ-ac1c5a','โครงการการยกระดับทักษะบุคลากรภาครัฐเพื่อตอบโจทย์ความต้องการของประเทศ',NULL,NULL,'output',2569,0,1,NULL,'2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,0),(29,20,NULL,'PJ-0d2b0d','โครงการสนับสุนการดำเนินงานตามนโยบายการใช้คลาวด์เป็นหลัก (Cloud First Policy)',NULL,NULL,'output',2569,0,1,NULL,'2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,0),(30,21,NULL,'PJ-78c14f','โครงการพัฒนาระบบบริหารเพื่อต่อต่อต้านการธระสแสเสร็มค้มครองครองรธรรม',NULL,NULL,'output',2569,0,1,NULL,'2026-01-01 07:47:27','2026-01-01 07:47:27',NULL,NULL,0),(31,NULL,NULL,NULL,'Root Project',NULL,NULL,'output',2568,0,1,NULL,'2026-01-01 08:27:02','2026-01-01 08:27:02',NULL,NULL,0),(32,NULL,31,NULL,'Child Project',NULL,NULL,'output',2568,0,1,NULL,'2026-01-01 08:27:02','2026-01-01 08:27:02',NULL,NULL,0);
/*!40000 ALTER TABLE `projects` ENABLE KEYS */;
UNLOCK TABLES;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50003 TRIGGER `trg_projects_check_circular_insert` BEFORE INSERT ON `projects` FOR EACH ROW BEGIN
    IF NEW.parent_id IS NOT NULL AND NEW.parent_id = 0 THEN 
         SET NEW.parent_id = NULL;
    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50003 TRIGGER `trg_projects_check_circular_update` BEFORE UPDATE ON `projects` FOR EACH ROW BEGIN
    DECLARE current_parent INT;
    
    IF NEW.parent_id IS NOT NULL AND (OLD.parent_id IS NULL OR NEW.parent_id != OLD.parent_id) THEN
        IF NEW.parent_id = NEW.id THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Error: Project cannot be its own parent.';
        END IF;
        
        SET current_parent = NEW.parent_id;
        
        
        WHILE current_parent IS NOT NULL DO
            IF current_parent = NEW.id THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Error: Circular reference detected in project hierarchy.';
            END IF;
            
            SELECT parent_id INTO current_parent FROM projects WHERE id = current_parent;
            IF current_parent = 0 THEN SET current_parent = NULL; END IF;
        END WHILE;
    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `provinces`
--

DROP TABLE IF EXISTS `provinces`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `provinces` (
  `id` int NOT NULL AUTO_INCREMENT,
  `code` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'รหัสจังหวัด',
  `name_th` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name_en` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT 'คำอธิบายเพิ่มเติม',
  `region` enum('central','north','northeast','east','west','south') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'central' COMMENT 'ภาค',
  `province_group_id` int DEFAULT NULL COMMENT 'FK: province_groups.id',
  `province_zone_id` int DEFAULT NULL COMMENT 'FK: province_zones.id',
  `inspection_zone_id` int DEFAULT NULL COMMENT 'FK: inspection_zones.id',
  `sort_order` int DEFAULT '0',
  `is_active` tinyint(1) DEFAULT '1',
  `deleted_at` timestamp NULL DEFAULT NULL COMMENT 'Soft delete',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` int DEFAULT NULL COMMENT 'ผู้สร้าง',
  `updated_by` int DEFAULT NULL COMMENT 'ผู้แก้ไขล่าสุด',
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  KEY `idx_provinces_deleted` (`deleted_at`)
) ENGINE=InnoDB AUTO_INCREMENT=231 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='จังหวัด';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `provinces`
--

LOCK TABLES `provinces` WRITE;
/*!40000 ALTER TABLE `provinces` DISABLE KEYS */;
INSERT INTO `provinces` VALUES (1,'10','กรุงเทพมหานคร','Bangkok',NULL,'central',NULL,NULL,NULL,10,1,NULL,'2026-01-01 07:42:31','2026-06-17 23:17:44',NULL,NULL),(154,'11','สมุทรปราการ','Samut Prakan',NULL,'central',NULL,NULL,NULL,11,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(155,'12','นนทบุรี','Nonthaburi',NULL,'central',NULL,NULL,NULL,12,1,NULL,'2026-06-17 23:34:56','2026-08-09 09:00:51',NULL,NULL),(156,'13','ปทุมธานี','Pathum Thani',NULL,'central',NULL,NULL,NULL,13,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(157,'14','พระนครศรีอยุธยา','Phra Nakhon Si Ayutthaya',NULL,'central',NULL,NULL,NULL,14,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(158,'15','อ่างทอง','Ang Thong',NULL,'central',NULL,NULL,NULL,15,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(159,'16','ลพบุรี','Lop Buri',NULL,'central',NULL,NULL,NULL,16,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(160,'17','สิงห์บุรี','Sing Buri',NULL,'central',NULL,NULL,NULL,17,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(161,'18','ชัยนาท','Chai Nat',NULL,'central',NULL,NULL,NULL,18,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(162,'19','สระบุรี','Saraburi',NULL,'central',NULL,NULL,NULL,19,1,NULL,'2026-06-17 23:34:56','2026-08-09 09:00:51',NULL,NULL),(163,'20','ชลบุรี','Chon Buri',NULL,'east',NULL,NULL,NULL,20,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(164,'21','ระยอง','Rayong',NULL,'east',NULL,NULL,NULL,21,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(165,'22','จันทบุรี','Chanthaburi',NULL,'east',NULL,NULL,NULL,22,1,NULL,'2026-06-17 23:34:56','2026-08-09 09:00:51',NULL,NULL),(166,'23','ตราด','Trat',NULL,'east',NULL,NULL,NULL,23,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(167,'24','ฉะเชิงเทรา','Chachoengsao',NULL,'east',NULL,NULL,NULL,24,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(168,'25','ปราจีนบุรี','Prachin Buri',NULL,'east',NULL,NULL,NULL,25,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(169,'26','นครนายก','Nakhon Nayok',NULL,'central',NULL,NULL,NULL,26,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(170,'27','สระแก้ว','Sa Kaeo',NULL,'east',NULL,NULL,NULL,27,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(171,'30','นครราชสีมา','Nakhon Ratchasima',NULL,'northeast',NULL,NULL,NULL,30,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(172,'31','บุรีรัมย์','Buri Ram',NULL,'northeast',NULL,NULL,NULL,31,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(173,'32','สุรินทร์','Surin',NULL,'northeast',NULL,NULL,NULL,32,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(174,'33','ศรีสะเกษ','Si Sa Ket',NULL,'northeast',NULL,NULL,NULL,33,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(175,'34','อุบลราชธานี','Ubon Ratchathani',NULL,'northeast',NULL,NULL,NULL,34,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(176,'35','ยโสธร','Yasothon',NULL,'northeast',NULL,NULL,NULL,35,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(177,'36','ชัยภูมิ','Chaiyaphum',NULL,'northeast',NULL,NULL,NULL,36,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(178,'37','อำนาจเจริญ','Amnat Charoen',NULL,'northeast',NULL,NULL,NULL,37,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(179,'38','บึงกาฬ','Bueng Kan',NULL,'northeast',NULL,NULL,NULL,38,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(180,'39','หนองบัวลำภู','Nong Bua Lam Phu',NULL,'northeast',NULL,NULL,NULL,39,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(181,'40','ขอนแก่น','Khon Kaen',NULL,'northeast',NULL,NULL,NULL,40,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(182,'41','อุดรธานี','Udon Thani',NULL,'northeast',NULL,NULL,NULL,41,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(183,'42','เลย','Loei',NULL,'northeast',NULL,NULL,NULL,42,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(184,'43','หนองคาย','Nong Khai',NULL,'northeast',NULL,NULL,NULL,43,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(185,'44','มหาสารคาม','Maha Sarakham',NULL,'northeast',NULL,NULL,NULL,44,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(186,'45','ร้อยเอ็ด','Roi Et',NULL,'northeast',NULL,NULL,NULL,45,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(187,'46','กาฬสินธุ์','Kalasin',NULL,'northeast',NULL,NULL,NULL,46,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(188,'47','สกลนคร','Sakon Nakhon',NULL,'northeast',NULL,NULL,NULL,47,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(189,'48','นครพนม','Nakhon Phanom',NULL,'northeast',NULL,NULL,NULL,48,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(190,'49','มุกดาหาร','Mukdahan',NULL,'northeast',NULL,NULL,NULL,49,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(191,'50','เชียงใหม่','Chiang Mai',NULL,'north',NULL,NULL,NULL,50,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(192,'51','ลำพูน','Lamphun',NULL,'north',NULL,NULL,NULL,51,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(193,'52','ลำปาง','Lampang',NULL,'north',NULL,NULL,NULL,52,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(194,'53','อุตรดิตถ์','Uttaradit',NULL,'north',NULL,NULL,NULL,53,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(195,'54','แพร่','Phrae',NULL,'north',NULL,NULL,NULL,54,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(196,'55','น่าน','Nan',NULL,'north',NULL,NULL,NULL,55,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(197,'56','พะเยา','Phayao',NULL,'north',NULL,NULL,NULL,56,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(198,'57','เชียงราย','Chiang Rai',NULL,'north',NULL,NULL,NULL,57,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(199,'58','แม่ฮ่องสอน','Mae Hong Son',NULL,'north',NULL,NULL,NULL,58,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(200,'60','นครสวรรค์','Nakhon Sawan',NULL,'central',NULL,NULL,NULL,60,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(201,'61','อุทัยธานี','Uthai Thani',NULL,'central',NULL,NULL,NULL,61,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(202,'62','กำแพงเพชร','Kamphaeng Phet',NULL,'central',NULL,NULL,NULL,62,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(203,'63','ตาก','Tak',NULL,'west',NULL,NULL,NULL,63,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(204,'64','สุโขทัย','Sukhothai',NULL,'central',NULL,NULL,NULL,64,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(205,'65','พิษณุโลก','Phitsanulok',NULL,'central',NULL,NULL,NULL,65,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(206,'66','พิจิตร','Phichit',NULL,'central',NULL,NULL,NULL,66,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(207,'67','เพชรบูรณ์','Phetchabun',NULL,'central',NULL,NULL,NULL,67,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(208,'70','ราชบุรี','Ratchaburi',NULL,'west',NULL,NULL,NULL,70,1,NULL,'2026-06-17 23:34:56','2026-08-09 09:00:51',NULL,NULL),(209,'71','กาญจนบุรี','Kanchanaburi',NULL,'west',NULL,NULL,NULL,71,1,NULL,'2026-06-17 23:34:56','2026-08-09 09:00:51',NULL,NULL),(210,'72','สุพรรณบุรี','Suphan Buri',NULL,'central',NULL,NULL,NULL,72,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(211,'73','นครปฐม','Nakhon Pathom',NULL,'central',NULL,NULL,NULL,73,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(212,'74','สมุทรสาคร','Samut Sakhon',NULL,'central',NULL,NULL,NULL,74,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(213,'75','สมุทรสงคราม','Samut Songkhram',NULL,'central',NULL,NULL,NULL,75,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(214,'76','เพชรบุรี','Phetchaburi',NULL,'west',NULL,NULL,NULL,76,1,NULL,'2026-06-17 23:34:56','2026-08-09 09:00:51',NULL,NULL),(215,'77','ประจวบคีรีขันธ์','Prachuap Khiri Khan',NULL,'west',NULL,NULL,NULL,77,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(216,'80','นครศรีธรรมราช','Nakhon Si Thammarat',NULL,'south',NULL,NULL,NULL,80,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(217,'81','กระบี่','Krabi',NULL,'south',NULL,NULL,NULL,81,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(218,'82','พังงา','Phang-nga',NULL,'south',NULL,NULL,NULL,82,1,NULL,'2026-06-17 23:34:56','2026-08-09 09:00:51',NULL,NULL),(219,'83','ภูเก็ต','Phuket',NULL,'south',NULL,NULL,NULL,83,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(220,'84','สุราษฎร์ธานี','Surat Thani',NULL,'south',NULL,NULL,NULL,84,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(221,'85','ระนอง','Ranong',NULL,'south',NULL,NULL,NULL,85,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(222,'86','ชุมพร','Chumphon',NULL,'south',NULL,NULL,NULL,86,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(223,'90','สงขลา','Songkhla',NULL,'south',NULL,NULL,NULL,90,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(224,'91','สตูล','Satun',NULL,'south',NULL,NULL,NULL,91,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(225,'92','ตรัง','Trang',NULL,'south',NULL,NULL,NULL,92,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(226,'93','พัทลุง','Phatthalung',NULL,'south',NULL,NULL,NULL,93,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(227,'94','ปัตตานี','Pattani',NULL,'south',NULL,NULL,NULL,94,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(228,'95','ยะลา','Yala',NULL,'south',NULL,NULL,NULL,95,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL),(229,'96','นราธิวาส','Narathiwat',NULL,'south',NULL,NULL,NULL,96,1,NULL,'2026-06-17 23:34:56','2026-06-17 23:34:56',NULL,NULL);
/*!40000 ALTER TABLE `provinces` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `role_permissions`
--

DROP TABLE IF EXISTS `role_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `role_permissions` (
  `role_id` int NOT NULL,
  `permission_id` int NOT NULL,
  PRIMARY KEY (`role_id`,`permission_id`),
  KEY `idx_rp_permission` (`permission_id`),
  CONSTRAINT `fk_rp_permission` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rp_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='แมปบทบาท-สิทธิ์';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `role_permissions`
--

LOCK TABLES `role_permissions` WRITE;
/*!40000 ALTER TABLE `role_permissions` DISABLE KEYS */;
INSERT INTO `role_permissions` VALUES (1,1),(2,1),(3,1),(4,1),(5,1),(6,1),(7,1),(8,1),(9,1),(10,1),(11,1),(1,2),(2,2),(3,2),(4,2),(5,2),(1,3),(2,3),(3,3),(4,3),(5,3),(1,4),(2,4),(1,5),(2,5),(3,5),(4,5),(5,5),(6,5),(7,5),(8,5),(9,5),(10,5),(11,5),(1,6),(2,6),(3,6),(4,6),(1,7),(2,7),(3,7),(4,7),(1,8),(2,8),(6,8),(7,8),(8,8),(1,9),(2,9),(6,9),(7,9),(8,9),(1,10),(2,10),(3,10),(4,10),(5,10),(6,10),(7,10),(8,10),(9,10),(10,10),(11,10),(1,11),(2,11),(4,11),(5,11),(1,12),(2,12),(3,12),(4,12),(5,12),(6,12),(7,12),(8,12),(9,12),(10,12),(11,12),(1,13),(1,14),(2,14),(1,15),(1,16),(1,17),(2,17),(3,17),(4,17),(5,17),(6,17),(7,17),(8,17),(9,17),(10,17),(11,17);
/*!40000 ALTER TABLE `role_permissions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `roles`
--

DROP TABLE IF EXISTS `roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `roles` (
  `id` int NOT NULL AUTO_INCREMENT,
  `code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name_th` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `is_system` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'บทบาทระบบ ลบ/แก้ code ไม่ได้',
  `is_active` tinyint(1) NOT NULL DEFAULT '1' COMMENT 'เปิด/ปิดการใช้งานบทบาท',
  `sort_order` int NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_roles_code` (`code`)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='บทบาทผู้ใช้ (RBAC)';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `roles`
--

LOCK TABLES `roles` WRITE;
/*!40000 ALTER TABLE `roles` DISABLE KEYS */;
INSERT INTO `roles` VALUES (1,'super_admin','ผู้ดูแลระบบสูงสุด','Super Administrator',NULL,1,1,1,'2026-06-17 15:04:18','2026-06-17 15:04:18'),(2,'org_admin','ผู้ดูแลหน่วยงาน','Organization Admin',NULL,0,1,2,'2026-06-17 15:04:18','2026-06-17 15:04:18'),(3,'planner','เจ้าหน้าที่แผน/จัดทำคำขอ','Planner',NULL,0,1,3,'2026-06-17 15:04:18','2026-06-17 15:04:18'),(4,'budget_editor','เจ้าหน้าที่งบประมาณ','Budget Editor',NULL,0,1,4,'2026-06-17 15:04:18','2026-06-17 15:04:18'),(5,'finance_officer','เจ้าหน้าที่การเงิน/เบิกจ่าย','Finance Officer',NULL,0,1,5,'2026-06-17 15:04:18','2026-06-17 15:04:18'),(6,'approver_division','ผู้อนุมัติระดับกอง','Division Approver',NULL,0,1,6,'2026-06-17 15:04:18','2026-06-17 15:04:18'),(7,'approver_department','ผู้อนุมัติระดับกรม','Department Approver',NULL,0,1,7,'2026-06-17 15:04:18','2026-06-17 15:04:18'),(8,'approver_ministry','ผู้อนุมัติระดับกระทรวง','Ministry Approver',NULL,0,1,8,'2026-06-17 15:04:18','2026-06-17 15:04:18'),(9,'auditor','ผู้ตรวจสอบ','Auditor',NULL,0,1,9,'2026-06-17 15:04:18','2026-06-17 15:04:18'),(10,'executive','ผู้บริหาร (ดูภาพรวม)','Executive',NULL,0,1,10,'2026-06-17 15:04:18','2026-06-17 15:04:18'),(11,'viewer','ผู้ดูข้อมูลทั่วไป','Viewer',NULL,0,1,11,'2026-06-17 15:04:18','2026-06-17 15:04:18');
/*!40000 ALTER TABLE `roles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `salary_increment_policies`
--

DROP TABLE IF EXISTS `salary_increment_policies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `salary_increment_policies` (
  `id` int NOT NULL AUTO_INCREMENT,
  `fiscal_year_id` int NOT NULL COMMENT 'FK: fiscal_years.id — ปีงบที่ policy มีผล',
  `employee_category` enum('civil_servant','government_employee','permanent_employee') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `max_percent` decimal(5,2) NOT NULL COMMENT 'อัตราประมาณการเลื่อน % — ใช้เต็มทุกคน',
  `is_active` tinyint(1) DEFAULT '1',
  `deleted_at` timestamp NULL DEFAULT NULL COMMENT 'Soft delete',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` int DEFAULT NULL COMMENT 'ผู้สร้าง',
  `updated_by` int DEFAULT NULL COMMENT 'ผู้แก้ไขล่าสุด',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_salary_increment_policy` (`fiscal_year_id`,`employee_category`),
  KEY `idx_salary_increment_policy_deleted` (`deleted_at`),
  CONSTRAINT `fk_salary_increment_policy_fiscal_year` FOREIGN KEY (`fiscal_year_id`) REFERENCES `fiscal_years` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='อัตราประมาณการเลื่อนเงินเดือนรายปีงบ×ประเภท — ห้ามฝังโค้ด';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `salary_increment_policies`
--

LOCK TABLES `salary_increment_policies` WRITE;
/*!40000 ALTER TABLE `salary_increment_policies` DISABLE KEYS */;
INSERT INTO `salary_increment_policies` VALUES (1,4,'civil_servant',3.00,1,NULL,'2026-08-15 08:10:11','2026-08-15 08:10:11',NULL,NULL),(2,4,'permanent_employee',3.00,1,NULL,'2026-08-15 08:10:11','2026-08-15 08:10:11',NULL,NULL),(3,4,'government_employee',4.00,1,NULL,'2026-08-15 08:10:11','2026-08-15 08:10:11',NULL,NULL);
/*!40000 ALTER TABLE `salary_increment_policies` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `salary_raise_progress`
--

DROP TABLE IF EXISTS `salary_raise_progress`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `salary_raise_progress` (
  `id` int NOT NULL AUTO_INCREMENT,
  `round_id` int NOT NULL COMMENT 'FK: salary_raise_rounds.id — ผูกกับรอบ ไม่ใช่ปีงบ',
  `organization_id` int NOT NULL COMMENT 'FK: organizations.id',
  `status` enum('completed','pending') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending' COMMENT 'เสร็จ=ใช้เงินเดือนจริง (actual) · รอ=ประมาณการ (estimated)',
  `completed_at` timestamp NULL DEFAULT NULL COMMENT 'เวลาที่เลื่อนเสร็จ',
  `doc_no` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'เลขที่หนังสือ/คำสั่งยืนยันการเลื่อน',
  `is_active` tinyint(1) DEFAULT '1',
  `deleted_at` timestamp NULL DEFAULT NULL COMMENT 'Soft delete',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` int DEFAULT NULL COMMENT 'ผู้สร้าง',
  `updated_by` int DEFAULT NULL COMMENT 'ผู้แก้ไขล่าสุด',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_salary_raise_progress` (`round_id`,`organization_id`),
  KEY `idx_salary_raise_progress_status` (`status`),
  KEY `idx_salary_raise_progress_deleted` (`deleted_at`),
  KEY `fk_salary_raise_progress_organization` (`organization_id`),
  CONSTRAINT `fk_salary_raise_progress_organization` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_salary_raise_progress_round` FOREIGN KEY (`round_id`) REFERENCES `salary_raise_rounds` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='สถานะการเลื่อนเงินเดือนรายหน่วย×รอบ — ตัวตัดสิน actual/estimated (ห้ามอนุมานจาก region)';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `salary_raise_progress`
--

LOCK TABLES `salary_raise_progress` WRITE;
/*!40000 ALTER TABLE `salary_raise_progress` DISABLE KEYS */;
/*!40000 ALTER TABLE `salary_raise_progress` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `salary_raise_rounds`
--

DROP TABLE IF EXISTS `salary_raise_rounds`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `salary_raise_rounds` (
  `id` int NOT NULL AUTO_INCREMENT,
  `round_month` enum('apr','oct') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'เม.ย. · ต.ค.',
  `round_year_be` smallint NOT NULL COMMENT 'ปี พ.ศ. ของรอบ',
  `effective_date` date NOT NULL COMMENT 'วันที่รอบนี้มีผล เช่น 2568-10-01',
  `fiscal_year_id` int NOT NULL COMMENT 'FK: fiscal_years.id — ปีงบที่รอบกระทบ',
  `include_in_budget` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'สวิตช์เดียว: รอบนี้นับในงบปีนี้ไหม',
  `is_active` tinyint(1) DEFAULT '1',
  `deleted_at` timestamp NULL DEFAULT NULL COMMENT 'Soft delete',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` int DEFAULT NULL COMMENT 'ผู้สร้าง',
  `updated_by` int DEFAULT NULL COMMENT 'ผู้แก้ไขล่าสุด',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_salary_raise_rounds` (`round_month`,`round_year_be`),
  KEY `idx_salary_raise_rounds_fiscal` (`fiscal_year_id`,`include_in_budget`),
  KEY `idx_salary_raise_rounds_deleted` (`deleted_at`),
  CONSTRAINT `fk_salary_raise_rounds_fiscal_year` FOREIGN KEY (`fiscal_year_id`) REFERENCES `fiscal_years` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='รอบเลื่อนเงินเดือน — แถวสร้างล่วงหน้า เปิดทีละรอบด้วย include_in_budget';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `salary_raise_rounds`
--

LOCK TABLES `salary_raise_rounds` WRITE;
/*!40000 ALTER TABLE `salary_raise_rounds` DISABLE KEYS */;
INSERT INTO `salary_raise_rounds` VALUES (1,'apr',2568,'2025-04-01',3,0,1,NULL,'2026-08-15 08:10:13','2026-08-15 08:10:13',NULL,NULL),(2,'oct',2568,'2025-10-01',4,1,1,NULL,'2026-08-15 08:10:13','2026-08-15 08:10:13',NULL,NULL),(3,'apr',2569,'2026-04-01',4,0,1,NULL,'2026-08-15 08:10:13','2026-08-15 08:10:13',NULL,NULL),(4,'oct',2569,'2026-10-01',5,0,1,NULL,'2026-08-15 08:10:13','2026-08-15 08:10:13',NULL,NULL);
/*!40000 ALTER TABLE `salary_raise_rounds` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `salary_scales`
--

DROP TABLE IF EXISTS `salary_scales`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `salary_scales` (
  `id` int NOT NULL AUTO_INCREMENT,
  `employee_category` enum('civil_servant','government_employee','permanent_employee') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'ข้าราชการ · พนักงานราชการ · ลูกจ้างประจำ',
  `level_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'ระดับตำแหน่ง',
  `effective_from` date NOT NULL COMMENT 'วันเริ่มใช้อัตราศาลนี้',
  `effective_to` date DEFAULT NULL COMMENT 'NULL = ใช้ถึงปัจจุบัน',
  `min_amount` decimal(12,2) NOT NULL COMMENT 'อัตราเงินเดือนขั้นต่ำ',
  `max_amount` decimal(12,2) NOT NULL COMMENT 'อัตราเงินเดือนขั้นสูง — เพดานตอนประมาณการเลื่อน',
  `doc_no` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'เลขที่คำสั่ง/ประกาศกำหนดอัตรา',
  `is_active` tinyint(1) DEFAULT '1',
  `deleted_at` timestamp NULL DEFAULT NULL COMMENT 'Soft delete',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` int DEFAULT NULL COMMENT 'ผู้สร้าง',
  `updated_by` int DEFAULT NULL COMMENT 'ผู้แก้ไขล่าสุด',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_salary_scales` (`employee_category`,`level_code`,`effective_from`),
  KEY `idx_salary_scales_deleted` (`deleted_at`),
  CONSTRAINT `chk_salary_scales_range` CHECK ((`max_amount` >= `min_amount`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='อัตราเงินเดือนขั้นต่ำ/ขั้นสูงรายระดับ — max_amount เป็นเพดานประมาณการเลื่อน';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `salary_scales`
--

LOCK TABLES `salary_scales` WRITE;
/*!40000 ALTER TABLE `salary_scales` DISABLE KEYS */;
/*!40000 ALTER TABLE `salary_scales` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `source_of_truth_mappings`
--

DROP TABLE IF EXISTS `source_of_truth_mappings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `source_of_truth_mappings` (
  `id` int NOT NULL AUTO_INCREMENT,
  `fiscal_year` int NOT NULL,
  `organization_id` int NOT NULL,
  `plan_id` int NOT NULL,
  `project_id` int NOT NULL,
  `activity_id` int NOT NULL,
  `is_official` tinyint(1) DEFAULT '1',
  `source` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'python_etl',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_org_year` (`organization_id`,`fiscal_year`),
  KEY `idx_activity` (`activity_id`),
  KEY `fk_source_of_truth_mappings_plan_id` (`plan_id`),
  KEY `fk_source_of_truth_mappings_project_id` (`project_id`),
  CONSTRAINT `fk_source_of_truth_mappings_activity_id` FOREIGN KEY (`activity_id`) REFERENCES `activities` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_source_of_truth_mappings_organization_id` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_source_of_truth_mappings_plan_id` FOREIGN KEY (`plan_id`) REFERENCES `plans` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_source_of_truth_mappings_project_id` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `source_of_truth_mappings`
--

LOCK TABLES `source_of_truth_mappings` WRITE;
/*!40000 ALTER TABLE `source_of_truth_mappings` DISABLE KEYS */;
INSERT INTO `source_of_truth_mappings` VALUES (1,2569,3,15,21,31,1,'python_etl','2026-01-03 21:55:57','2026-01-03 21:55:57');
/*!40000 ALTER TABLE `source_of_truth_mappings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `target_types`
--

DROP TABLE IF EXISTS `target_types`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `target_types` (
  `id` int NOT NULL AUTO_INCREMENT,
  `code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'รหัสประเภทเป้าหมาย',
  `name_th` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'ชื่อประเภทเป้าหมาย',
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `is_active` tinyint(1) DEFAULT '1',
  `sort_order` int DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_target_types_code` (`code`)
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='ประเภทเป้าหมาย';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `target_types`
--

LOCK TABLES `target_types` WRITE;
/*!40000 ALTER TABLE `target_types` DISABLE KEYS */;
INSERT INTO `target_types` VALUES (3,'TGX-d8cmxx','ประเภทเป้าหมายสำหรับเทสต์ d8cmxx','',1,0,'2026-06-14 03:34:12','2026-06-14 03:34:12'),(5,'TGX-d8gh8n','ประเภทเป้าหมายสำหรับเทสต์ d8gh8n','',1,0,'2026-06-14 03:37:15','2026-06-14 03:37:15'),(6,'TGX-d8ne6x','ประเภทเป้าหมายสำหรับเทสต์ d8ne6x','',1,0,'2026-06-14 03:42:38','2026-06-14 03:42:38'),(8,'TGX-d9u4cm','ประเภทเป้าหมายสำหรับเทสต์ d9u4cm','',1,0,'2026-06-14 04:15:46','2026-06-14 04:15:46');
/*!40000 ALTER TABLE `target_types` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_access_grants`
--

DROP TABLE IF EXISTS `user_access_grants`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_access_grants` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `role_id` int NOT NULL,
  `scope_type` enum('organization','all','category','region') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'organization',
  `scope_ref_id` int DEFAULT NULL COMMENT 'NULL เมื่อ scope=all',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_grant` (`user_id`,`role_id`,`scope_type`,`scope_ref_id`),
  KEY `idx_grant_user` (`user_id`),
  KEY `idx_grant_scope` (`scope_type`,`scope_ref_id`),
  KEY `fk_grant_role` (`role_id`),
  CONSTRAINT `fk_grant_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_grant_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='การมอบบทบาท+ขอบเขตให้ผู้ใช้';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_access_grants`
--

LOCK TABLES `user_access_grants` WRITE;
/*!40000 ALTER TABLE `user_access_grants` DISABLE KEYS */;
/*!40000 ALTER TABLE `user_access_grants` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` int NOT NULL AUTO_INCREMENT,
  `email` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `password` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `avatar` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `role` enum('admin','editor','viewer') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'viewer',
  `is_active` tinyint(1) DEFAULT '1',
  `department` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `last_login_at` timestamp NULL DEFAULT NULL,
  `thaid_sub` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`),
  UNIQUE KEY `uniq_thaid_sub` (`thaid_sub`)
) ENGINE=InnoDB AUTO_INCREMENT=314 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES (1,'admin@hrbudget.com','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi','Administrator',NULL,'admin',1,'IT','2025-12-12 14:52:00','2025-12-12 14:52:00',NULL,NULL),(2,'admin@moj.go.th','$2y$10$EOT5yECB0sAZXYb9M7ez1ep8ZLZC4s/5ma/UCDySeV1fx7.zD/MeS','Admin User',NULL,'admin',1,'IT','2025-12-13 04:13:56','2026-01-17 03:12:10','2026-01-17 03:12:10',NULL),(3,'viewer@moj.go.th','$2y$10$AUOll9s5YC2eeRKCsn.sa.aaoI2j0hzwvB9TbDtSQ0lpoHqrXfxhi','Viewer User',NULL,'viewer',1,'Finance','2025-12-13 04:13:57','2025-12-14 03:59:16',NULL,NULL),(5,'editor@moj.go.th','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi','Editor User',NULL,'editor',1,'กรมคุมประพฤติ','2025-12-14 03:59:16','2025-12-14 03:59:16',NULL,NULL),(189,'thaid.user@moj.go.th','$2y$10$hT6j7Hu6gre5QZb.PO1Nk.GAKWjwDwdWSIEYNwgPWBkFn3.AwJlzS','ผู้ใช้ ThaID (Mock)',NULL,'viewer',1,'กระทรวงยุติธรรม','2025-12-18 11:30:51','2025-12-18 11:30:51',NULL,NULL);
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Temporary view structure for view `v_kpi_dashboard`
--

DROP TABLE IF EXISTS `v_kpi_dashboard`;
/*!50001 DROP VIEW IF EXISTS `v_kpi_dashboard`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_kpi_dashboard` AS SELECT
 ks.code AS `source_code`,
 ks.name_th AS `source_name`,
 kd.code AS `kpi_code`,
 kd.name_th AS `kpi_name`,
 kd.metric_type,
 kd.unit,
 kt.fiscal_year,
 kt.period_type,
 kt.period_value,
 kt.target_value,
 kt.threshold_warning,
 kt.threshold_critical,
 COALESCE(ka.actual_value, 0) AS `actual_value`,
 COALESCE(ka.achievement_rate, 0) AS `achievement_rate`,
 COALESCE(ka.status, 'pending') AS `status`,
 ka.recorded_date,
 kd.color_good,
 kd.color_warning,
 kd.color_bad
 FROM `kpi_sources` ks
 JOIN `kpi_definitions` kd ON kd.kpi_source_id = ks.id
 JOIN `kpi_targets` kt ON kt.kpi_definition_id = kd.id
 LEFT JOIN `kpi_actuals` ka ON ka.kpi_target_id = kt.id
 WHERE ks.is_active = 1 AND kd.is_active = 1 AND kt.is_active = 1*/;
SET character_set_client = @saved_cs_client;

--
-- Temporary view structure for view `v_organizations_hierarchy`
--

DROP TABLE IF EXISTS `v_organizations_hierarchy`;
/*!50001 DROP VIEW IF EXISTS `v_organizations_hierarchy`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `v_organizations_hierarchy` AS SELECT
 o.id, o.parent_id, o.code, o.name_th, o.abbreviation, o.budget_allocated, o.level, o.org_type, o.province_code, o.region, o.contact_phone, o.contact_email, o.address, o.sort_order, o.is_active, o.created_at, o.updated_at,
 p.name_th AS `parent_name`, p.code AS `parent_code`,
 CASE o.org_type WHEN 'ministry' THEN 'กระทรวง' WHEN 'department' THEN 'กรม' WHEN 'division' THEN 'กอง/สำนัก' WHEN 'section' THEN 'กลุ่มงาน' WHEN 'province' THEN 'จังหวัด' WHEN 'office' THEN 'ส่วนราชการ' ELSE 'อื่นๆ' END AS `org_type_label`,
 CASE o.region WHEN 'central' THEN 'ส่วนกลาง' WHEN 'regional' THEN 'ส่วนภูมิภาค' WHEN 'provincial' THEN 'จังหวัด' WHEN 'central_in_region' THEN 'ส่วนกลางที่ตั้งอยู่ในภูมิภาค' ELSE 'ไม่ระบุ' END AS `region_label`
 FROM `organizations` o
 LEFT JOIN `organizations` p ON o.parent_id = p.id*/;
SET character_set_client = @saved_cs_client;

--
-- Table structure for table `vacancy_recruitment`
--

DROP TABLE IF EXISTS `vacancy_recruitment`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `vacancy_recruitment` (
  `id` int NOT NULL AUTO_INCREMENT,
  `position_id` int NOT NULL COMMENT 'FK: positions.id',
  `fiscal_year_id` int NOT NULL COMMENT 'FK: fiscal_years.id — หลักฐานผูกกับปีงบ',
  `type` enum('transfer_request','eligibility_list','ready_to_fill') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'หนังสือขอรับโอน · ประกาศขึ้นบัญชี · อัตราพร้อมบรรจุ',
  `doc_no` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'เลขที่หนังสือ/ประกาศ',
  `doc_date` date DEFAULT NULL COMMENT 'วันที่หนังสือ/ประกาศ',
  `is_active` tinyint(1) DEFAULT '1',
  `deleted_at` timestamp NULL DEFAULT NULL COMMENT 'Soft delete',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` int DEFAULT NULL COMMENT 'ผู้สร้าง',
  `updated_by` int DEFAULT NULL COMMENT 'ผู้แก้ไขล่าสุด',
  PRIMARY KEY (`id`),
  KEY `idx_vacancy_recruitment_lookup` (`position_id`,`fiscal_year_id`,`type`),
  KEY `idx_vacancy_recruitment_fiscal` (`fiscal_year_id`),
  KEY `idx_vacancy_recruitment_deleted` (`deleted_at`),
  CONSTRAINT `fk_vacancy_recruitment_fiscal_year` FOREIGN KEY (`fiscal_year_id`) REFERENCES `fiscal_years` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_vacancy_recruitment_position` FOREIGN KEY (`position_id`) REFERENCES `positions` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='หลักฐานการสรรหาของอัตราว่างรายปีงบ — เกณฑ์อัตราพร้อมบรรจุเป็นข้อมูล ไม่ฝังโค้ด';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `vacancy_recruitment`
--

LOCK TABLES `vacancy_recruitment` WRITE;
/*!40000 ALTER TABLE `vacancy_recruitment` DISABLE KEYS */;
/*!40000 ALTER TABLE `vacancy_recruitment` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Dumping events for database 'hr_budget'
--

--
-- Dumping routines for database 'hr_budget'
--

--
-- Current Database: `hr_budget`
--


--
-- Final view structure for view `v_kpi_dashboard`
--

/*!50001 DROP VIEW IF EXISTS `v_kpi_dashboard`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */

/*!50001 VIEW `v_kpi_dashboard` AS select ks.`code` AS `source_code`,ks.`name_th` AS `source_name`,kd.`code` AS `kpi_code`,kd.`name_th` AS `kpi_name`,kd.`metric_type`,kd.`unit`,kt.`fiscal_year`,kt.`period_type`,kt.`period_value`,kt.`target_value`,kt.`threshold_warning`,kt.`threshold_critical`,coalesce(ka.`actual_value`,0) AS `actual_value`,coalesce(ka.`achievement_rate`,0) AS `achievement_rate`,coalesce(ka.`status`,'pending') AS `status`,ka.`recorded_date`,kd.`color_good`,kd.`color_warning`,kd.`color_bad` from `kpi_sources` ks join `kpi_definitions` kd on kd.`kpi_source_id` = ks.`id` join `kpi_targets` kt on kt.`kpi_definition_id` = kd.`id` left join `kpi_actuals` ka on ka.`kpi_target_id` = kt.`id` where ks.`is_active` = 1 and kd.`is_active` = 1 and kt.`is_active` = 1 */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `v_organizations_hierarchy`
--

/*!50001 DROP VIEW IF EXISTS `v_organizations_hierarchy`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */

/*!50001 VIEW `v_organizations_hierarchy` AS select o.`id`,o.`parent_id`,o.`code`,o.`name_th`,o.`abbreviation`,o.`budget_allocated`,o.`level`,o.`org_type`,o.`province_code`,o.`region`,o.`contact_phone`,o.`contact_email`,o.`address`,o.`sort_order`,o.`is_active`,o.`created_at`,o.`updated_at`,p.`name_th` AS `parent_name`,p.`code` AS `parent_code`,case o.`org_type` when 'ministry' then 'กระทรวง' when 'department' then 'กรม' when 'division' then 'กอง/สำนัก' when 'section' then 'กลุ่มงาน' when 'province' then 'จังหวัด' when 'office' then 'ส่วนราชการ' else 'อื่นๆ' end AS `org_type_label`,case o.`region` when 'central' then 'ส่วนกลาง' when 'regional' then 'ส่วนภูมิภาค' when 'provincial' then 'จังหวัด' when 'central_in_region' then 'ส่วนกลางที่ตั้งอยู่ในภูมิภาค' else 'ไม่ระบุ' end AS `region_label` from `organizations` o left join `organizations` p on o.`parent_id` = p.`id` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-08-31  0:56:17

-- Fiscal P2 columns (migrations 094-096). Guarded so re-importing an older
-- snapshot or a database that already has the columns stays idempotent.
SET @has_fiscal_expense = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'expense_types'
      AND COLUMN_NAME = 'fiscal_code'
);
SET @ddl = IF(@has_fiscal_expense = 0,
    "ALTER TABLE expense_types ADD COLUMN fiscal_code CHAR(3) NULL AFTER id",
    "DO 0");
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_category_fiscal = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'budget_categories'
      AND COLUMN_NAME = 'fiscal_code'
);
SET @ddl = IF(@has_category_fiscal = 0,
    "ALTER TABLE budget_categories
        ADD COLUMN fiscal_code CHAR(20) NULL,
        ADD COLUMN fiscal_code_parent CHAR(13) NULL,
        ADD COLUMN activity_code CHAR(17) NULL,
        ADD COLUMN expense_cat_code CHAR(3) NULL",
    "DO 0");
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_plan_activity = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'plans'
      AND COLUMN_NAME = 'activity_code'
);
SET @ddl = IF(@has_plan_activity = 0,
    "ALTER TABLE plans ADD COLUMN activity_code CHAR(17) NULL",
    "DO 0");
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Same keys as migrations 094/095. Guarded by index name, not column name,
-- because snapshots created after the columns exist still need the keys.
SET @has_et_fiscal_key = (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'expense_types'
      AND INDEX_NAME = 'uk_expense_types_fiscal_code'
);
SET @ddl = IF(@has_et_fiscal_key = 0,
    "ALTER TABLE expense_types ADD UNIQUE KEY uk_expense_types_fiscal_code (fiscal_code)",
    "DO 0");
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_bc_fiscal_key = (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'budget_categories'
      AND INDEX_NAME = 'uk_fiscal_code'
);
SET @ddl = IF(@has_bc_fiscal_key = 0,
    "ALTER TABLE budget_categories
        ADD UNIQUE KEY uk_fiscal_code (fiscal_code),
        ADD KEY idx_fiscal_parent (fiscal_code_parent),
        ADD KEY idx_activity_code (activity_code),
        ADD KEY idx_expense_cat (expense_cat_code)",
    "DO 0");
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_plan_activity_key = (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'plans'
      AND INDEX_NAME = 'idx_activity_code'
);
SET @ddl = IF(@has_plan_activity_key = 0,
    "ALTER TABLE plans ADD KEY idx_activity_code (activity_code)",
    "DO 0");
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Fiscal P2 seed + projects column (migrations 094-097). Mirrors the
-- migrations so an imported snapshot is schema- and data-equivalent to a
-- fully migrated database. Idempotent: column/index guards, INSERT IGNORE,
-- and fiscal_code IS NULL updates make a second import a no-op.
SET NAMES 'utf8mb4' COLLATE 'utf8mb4_unicode_ci';

SET @has_projects_fiscal = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'projects'
      AND COLUMN_NAME = 'fiscal_code'
);
SET @ddl = IF(@has_projects_fiscal = 0,
    "ALTER TABLE projects ADD COLUMN fiscal_code CHAR(20) NULL COMMENT 'รหัสงบประมาณ 20 หลัก — คอลัมน์ รหัสงบประมาณ (16002_รหัสงบประมาณ.xlsx sheet 16002)'",
    "DO 0");
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_projects_fiscal_key = (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'projects'
      AND INDEX_NAME = 'uk_fiscal_code'
);
SET @ddl = IF(@has_projects_fiscal_key = 0,
    "ALTER TABLE projects ADD UNIQUE KEY uk_fiscal_code (fiscal_code)",
    "DO 0");
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Migration 094: codes 031/032/050 are new rows; 010/020/041 map onto the
-- three existing rows. ET-914f and ET-dc9b stay NULL (no source category).
INSERT IGNORE INTO expense_types (code, name_th, fiscal_code, sort_order, is_active) VALUES
    ('ET-552e', 'ครุภัณฑ์และค่าจ้างบริการ', '031', 7, 1),
    ('ET-12e2', 'ค่าก่อสร้างและปรับปรุงอาคาร', '032', 8, 1),
    ('ET-8035', 'ค่าใช้จ่ายโครงการ', '050', 9, 1);

UPDATE expense_types SET fiscal_code = '010' WHERE code = 'ET-dda6' AND fiscal_code IS NULL;
UPDATE expense_types SET fiscal_code = '020' WHERE code = 'ET-57d1' AND fiscal_code IS NULL;
UPDATE expense_types SET fiscal_code = '041' WHERE code = 'ET-8d6b' AND fiscal_code IS NULL;
UPDATE expense_types SET fiscal_code = '031' WHERE code = 'ET-552e' AND fiscal_code IS NULL;
UPDATE expense_types SET fiscal_code = '032' WHERE code = 'ET-12e2' AND fiscal_code IS NULL;
UPDATE expense_types SET fiscal_code = '050' WHERE code = 'ET-8035' AND fiscal_code IS NULL;

-- Migration 096: agency label so the by-agency report resolves a Thai name.
INSERT IGNORE INTO divisions (code, name_th, type, is_active, sort_order)
VALUES ('16002', 'สำนักงานปลัดกระทรวงยุติธรรม', 'central', 1, 1);

-- Migration 097: derived columns for any 20-digit fiscal_code rows.
UPDATE budget_categories
   SET fiscal_code_parent = SUBSTR(fiscal_code, 1, 13),
       expense_cat_code = SUBSTR(fiscal_code, 13, 3)
 WHERE fiscal_code REGEXP '^[0-9]{20}$'
   AND (fiscal_code_parent IS NULL OR expense_cat_code IS NULL);

-- Remove scratch/E2E rows that leaked into the dump, so a database built from
-- this snapshot never contains them. Children first for the FK checks that are
-- re-enabled above. Ids are the leaked draft requests/plan captured in DB-07.
DELETE FROM budget_request_approvals WHERE budget_request_id IN (506, 507, 508, 511);
DELETE FROM budget_request_items WHERE budget_request_id IN (506, 507, 508, 511);
DELETE FROM budget_requests WHERE id IN (506, 507, 508, 511);
DELETE FROM plans WHERE id = 22;
