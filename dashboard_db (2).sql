-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Sep 27, 2025 at 12:11 AM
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
(1, 'Janelle', 'ja@gmail.com', '$2y$10$MxNvZx8eaEi1lJ8TIlrhseUCsf.I44IraUAVoAO5FS9tyjnLYN.L6'),
(2, 'janelles', 'jane@gmail.com', '$2y$10$zvJ0bhv4gWmDPuDfyl6bhud.Ycbwqi3V.XdCAUE.jrgJcN2DtHslC'),
(3, 'Jaxxx', 'jaz@gmail.com', '$2y$10$Lfx/U4OYMVR3bsgSZCPc6OkoBbRQL/AekcXSvNm6iwqovpjJkNPSW');

-- --------------------------------------------------------

--
-- Table structure for table `requests`
--

CREATE TABLE `requests` (
  `id` int(11) NOT NULL,
  `firstname` varchar(100) NOT NULL,
  `lastname` varchar(100) NOT NULL,
  `address` varchar(255) NOT NULL,
  `studentid` varchar(50) NOT NULL,
  `course` varchar(100) NOT NULL,
  `request_date` datetime NOT NULL,
  `document_type` varchar(100) NOT NULL,
  `other_request` text DEFAULT NULL,
  `status` varchar(50) DEFAULT 'Pending',
  `schedule_date` date NOT NULL,
  `schedule_time` time NOT NULL,
  `email` varchar(100) NOT NULL,
  `quantity` int(11) DEFAULT 1,
  `cys` varchar(100) DEFAULT NULL,
  `purpose` varchar(255) DEFAULT NULL,
  `selected_date` date DEFAULT NULL,
  `selected_time` time DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `requests`
--

INSERT INTO `requests` (`id`, `firstname`, `lastname`, `address`, `studentid`, `course`, `request_date`, `document_type`, `other_request`, `status`, `schedule_date`, `schedule_time`, `email`, `quantity`, `cys`, `purpose`, `selected_date`, `selected_time`) VALUES
(1, 'er', 'wer www', 'tagumbao', '3', 'BSCS 3 hexa', '2025-10-09 15:00:00', 'Transcript of Records', 'dfdsf', 'Declined', '2025-10-09', '03:00:00', 'kiritokun2526@gmail.com', 1, NULL, NULL, NULL, NULL),
(2, 'er', 'wer www', 'tagumbao', '3', 'BSCS 3 hexa', '2025-09-20 16:00:00', 'Certificate of Grades', 'asaffasfdwadw', 'Voided', '2025-09-20', '04:00:00', 'kiritokun2526@gmail.com', 1, NULL, NULL, NULL, NULL),
(3, 'er', 'wer www', 'tagumbao', '3', 'BSCS 3 hexa', '2025-09-27 16:00:00', 'Certificate of Enrollment', 'jhgfjhfjhgfjfjhgfjhfh', 'void', '2025-09-27', '04:00:00', 'kiritokun2526@gmail.com', 1, NULL, NULL, NULL, NULL),
(4, 'er', 'wer www', 'tagumbao', '3', 'BSCS 3 hexa', '2025-09-20 15:00:00', 'Certificate of Enrollment', 'sawdwadadad', 'void', '2025-09-20', '03:00:00', 'kiritokun2526@gmail.com', 1, NULL, NULL, NULL, NULL),
(5, 'scott', '', 'tagumbao', '3', 'BSCS 3 hexa', '2025-10-25 16:00:00', 'Certificate of Enrollment', 'wadwasdwasd', 'Approved', '2025-10-25', '04:00:00', 'scottisplayingrn@gmail.com', 1, NULL, NULL, NULL, NULL),
(6, 'scott', '', 'tagumbao', '3', 'BSCS 3 hexa', '2025-10-31 16:00:00', 'Certificate of Enrollment', 'faasfsaf', 'Pending', '2025-10-31', '04:00:00', 'scottisplayingrn@gmail.com', 1, NULL, NULL, NULL, NULL),
(7, 'scott', '', 'tagumbao', '3', 'BSCS 3 hexa', '2025-10-24 15:00:00', 'Certificate of Enrollment', 'adwad', 'Pending', '2025-10-24', '03:00:00', 'scottisplayingrn@gmail.com', 1, NULL, NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `request_history`
--

CREATE TABLE `request_history` (
  `id` int(11) NOT NULL,
  `request_id` int(11) NOT NULL,
  `action` varchar(50) NOT NULL,
  `action_date` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `request_history`
--

INSERT INTO `request_history` (`id`, `request_id`, `action`, `action_date`) VALUES
(1, 2, 'Voided', '2025-09-19 12:28:04'),
(2, 1, 'Declined', '2025-09-19 12:30:35'),
(3, 5, 'Approved', '2025-09-26 13:53:51');

-- --------------------------------------------------------

--
-- Table structure for table `schedule`
--

CREATE TABLE `schedule` (
  `id` int(11) NOT NULL,
  `email` varchar(255) NOT NULL,
  `count` int(11) NOT NULL DEFAULT 0,
  `status` varchar(50) NOT NULL DEFAULT 'pending',
  `datetime` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `schedules`
--

CREATE TABLE `schedules` (
  `id` int(11) NOT NULL,
  `date` date NOT NULL,
  `slot` varchar(5) NOT NULL,
  `email` varchar(255) DEFAULT NULL,
  `count_slot` int(11) DEFAULT 0,
  `status` varchar(20) DEFAULT 'pending'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `schedules`
--

INSERT INTO `schedules` (`id`, `date`, `slot`, `email`, `count_slot`, `status`) VALUES
(1, '2025-09-24', 'PM', '', 1, 'pending');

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
(2, '122222', 'jJz', 'jaz@gmail.com', '$2y$10$0VFsfQtAnogCPkAX34a3KO9AGq2nngOlw1oAzMz8e66jObITP.Q4.', '2025-09-16 16:46:03');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `student_id` varchar(7) DEFAULT NULL,
  `fullname` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('student','admin') DEFAULT 'student',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `student_id`, `fullname`, `email`, `password`, `role`, `created_at`) VALUES
(1, NULL, 'Doss', 'senseigenos1005@gmail.com', '$2y$10$G8E0hOImoNDlmRoA7wqlHOtwEshHhjE32QyxbiqsZxIBiZHCuv.4S', 'student', '2025-09-26 13:17:33'),
(2, NULL, 'Doss', 'scottisplayingrn@gmail.com', '$2y$10$njsHaPq/zbP2tZFck9X68.40Q1IcnoFVaQD460S6RuONemqeKyAA6', 'student', '2025-09-26 13:19:08'),
(3, NULL, 'admin', 'admin@gmail.com', '$2y$10$VKw81FbA/VGWasA58OCdPO9lsg.4JLJZfb3vNAPfle90Ou6z.CYvm', 'admin', '2025-09-26 13:23:23');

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
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `request_history`
--
ALTER TABLE `request_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `request_id` (`request_id`);

--
-- Indexes for table `schedule`
--
ALTER TABLE `schedule`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `schedules`
--
ALTER TABLE `schedules`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_date_slot` (`date`,`slot`);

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
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD UNIQUE KEY `student_id` (`student_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admin`
--
ALTER TABLE `admin`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `requests`
--
ALTER TABLE `requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `request_history`
--
ALTER TABLE `request_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `schedule`
--
ALTER TABLE `schedule`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `schedules`
--
ALTER TABLE `schedules`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `site_settings`
--
ALTER TABLE `site_settings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `students`
--
ALTER TABLE `students`
  MODIFY `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `request_history`
--
ALTER TABLE `request_history`
  ADD CONSTRAINT `request_history_ibfk_1` FOREIGN KEY (`request_id`) REFERENCES `requests` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
