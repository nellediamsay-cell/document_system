-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 03, 2026 at 04:40 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `dashboard_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `admin`
--

CREATE TABLE `admin` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `password` varchar(2555) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `admin`
--

INSERT INTO `admin` (`id`, `name`, `email`, `password`) VALUES
(1, 'Janelle', 'ja@gmail.com', '$2y$10$n0juv1g5fWP.X7dEJNR01e0fPEWssndje4zdZjwiN4Ayjmz6yZ9QW'),
(2, 'janelles', 'jane@gmail.com', '$2y$10$zvJ0bhv4gWmDPuDfyl6bhud.Ycbwqi3V.XdCAUE.jrgJcN2DtHslC'),
(3, 'Jaxxx', 'jaz@gmail.com', '$2y$10$Lfx/U4OYMVR3bsgSZCPc6OkoBbRQL/AekcXSvNm6iwqovpjJkNPSW'),
(4, 'New Admin', 'newadmin@gmail.com', '$2y$10$m/kAYkd3qrW./xEpYAbPAeJqo68U/KDHmcB5SvzVGZXU35pgMkf8G');

-- --------------------------------------------------------

--
-- Table structure for table `requests`
--

CREATE TABLE `requests` (
  `id` int(11) NOT NULL,
  `user_id` int(11) UNSIGNED DEFAULT NULL,
  `firstname` varchar(100) NOT NULL,
  `lastname` varchar(100) NOT NULL,
  `address` text DEFAULT NULL,
  `studentid` varchar(50) DEFAULT NULL,
  `birthdate` date DEFAULT NULL,
  `course` varchar(100) DEFAULT NULL,
  `entry_year` year(4) DEFAULT NULL,
  `request_date` datetime DEFAULT NULL,
  `schedule_date` date DEFAULT NULL,
  `schedule_time` time DEFAULT NULL,
  `document_type` varchar(255) DEFAULT NULL,
  `other_request` varchar(255) DEFAULT NULL,
  `status` enum('Pending','Approved','Declined','Ready for Pickup','Released','Voided') DEFAULT 'Pending',
  `quantity` int(11) NOT NULL DEFAULT 1,
  `released_at` datetime DEFAULT NULL,
  `void_reason` text DEFAULT NULL,
  `decline_reason` text DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `requests`
--

INSERT INTO `requests` (`id`, `user_id`, `firstname`, `lastname`, `address`, `studentid`, `birthdate`, `course`, `entry_year`, `request_date`, `schedule_date`, `schedule_time`, `document_type`, `other_request`, `status`, `quantity`, `released_at`, `void_reason`, `decline_reason`, `email`) VALUES
(1, 3, 'Arron', 'Mamaril', 'abgon, grenfjf,hdhd', '23-7395', NULL, 'bscs 4 hexa', NULL, '2026-11-03 10:48:01', '2026-11-04', '09:00:00', 'Certificate of Enrollment', '', 'Released', 1, '2026-11-03 10:54:14', NULL, NULL, 'seikhunjaezerosix@gmail.com'),
(2, 4, 'James', 'Pagtu', 'ABAGON, GERONA, TARLAC', '23-1234', NULL, 'BSCS - 4 HEXA', NULL, '2026-11-03 11:00:21', '2026-11-06', '13:00:00', 'Certificate of Grades', '', 'Approved', 1, NULL, NULL, NULL, 'arronmamaril2@gmail.com'),
(3, 5, 'User', '', 'caturay, gerona, tarlac', '23-1235', NULL, 'bscs 4 hexa', NULL, '2026-11-03 11:13:16', '2026-11-06', '13:00:00', 'Transcript of Records', '', 'Approved', 1, NULL, NULL, NULL, 'newuser@gmail.com');

-- --------------------------------------------------------

--
-- Table structure for table `request_history`
--

CREATE TABLE `request_history` (
  `id` int(11) NOT NULL,
  `request_id` int(11) NOT NULL,
  `action` varchar(50) NOT NULL,
  `action_date` datetime NOT NULL DEFAULT current_timestamp(),
  `reason` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `request_history`
--

INSERT INTO `request_history` (`id`, `request_id`, `action`, `action_date`, `reason`) VALUES
(1, 1, 'Approved', '2026-11-03 10:49:28', NULL),
(2, 1, 'Ready for Pickup', '2026-11-03 10:52:18', NULL),
(3, 1, 'Released', '2026-11-03 10:54:14', NULL),
(4, 3, 'Approved', '2026-11-03 11:19:18', NULL),
(5, 2, 'Approved', '2026-11-03 11:19:27', NULL),
(6, 2, 'Rescheduled', '2026-11-03 11:19:41', 'Updated pickup schedule to 2026-11-06 13:00:00.'),
(7, 3, 'Rescheduled', '2026-11-03 11:19:55', 'Updated pickup schedule to 2026-11-06 13:00:00.');

-- --------------------------------------------------------

--
-- Table structure for table `site_settings`
--

CREATE TABLE `site_settings` (
  `id` int(11) NOT NULL,
  `logo` varchar(255) NOT NULL,
  `school_name` varchar(255) NOT NULL,
  `department_logo` varchar(255) DEFAULT 'img/cs.png',
  `department_name` varchar(255) DEFAULT 'Department of Computer Studies'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `site_settings`
--

INSERT INTO `site_settings` (`id`, `logo`, `school_name`, `department_logo`, `department_name`) VALUES
(1, 'img/logo.png', 'sarap mo pia', 'img/cs.png', 'kulto ni janelle');

-- --------------------------------------------------------

--
-- Table structure for table `students`
--

CREATE TABLE `students` (
  `id` int(11) UNSIGNED NOT NULL,
  `student_id` varchar(50) NOT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `students`
--

INSERT INTO `students` (`id`, `student_id`, `name`, `email`, `password`, `created_at`) VALUES
(1, '1203393', '0', '0', '0', '2025-09-16 16:16:03'),
(2, '122222', 'jJz', 'jaz@gmail.com', '$2y$10$0VFsfQtAnogCPkAX34a3KO9AGq2nngOlw1oAzMz8e66jObITP.Q4.', '2025-09-16 16:46:03'),
(3, '23-7395', 'Arron Mamaril', 'seikhunjaezerosix@gmail.com', '$2y$10$R6TpEwuGlDgAJIKO6Kj9veuri89e6KgP/qtchhyav3DFlPeS3/pcS', '2026-11-02 01:40:49'),
(4, '23-1234', 'James Pagtu', 'arronmamaril2@gmail.com', '$2y$10$MWZW1ODGKbnFh/4ULNI9fuZVjLRTatPW.uEKY2Qla11qAA9jspZ1m', '2026-11-03 02:59:35'),
(5, '23-1235', 'User', 'newuser@gmail.com', '$2y$10$UTNCNXxLpC/OsRlxheyBMO9Bdwh5shfBA/TeDijIbJ59iE8jWtlCi', '2026-11-03 03:12:18');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admin`
--
ALTER TABLE `admin`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `requests`
--
ALTER TABLE `requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `request_history`
--
ALTER TABLE `request_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `request_id` (`request_id`);

--
-- Indexes for table `site_settings`
--
ALTER TABLE `site_settings`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `students`
--
ALTER TABLE `students`
  ADD PRIMARY KEY (`id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admin`
--
ALTER TABLE `admin`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `requests`
--
ALTER TABLE `requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `request_history`
--
ALTER TABLE `request_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `site_settings`
--
ALTER TABLE `site_settings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `students`
--
ALTER TABLE `students`
  MODIFY `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
