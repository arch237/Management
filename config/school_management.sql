-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Oct 06, 2025 at 09:01 AM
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
-- Database: `school_management`
--

-- --------------------------------------------------------

--
-- Table structure for table `attendance`
--

CREATE TABLE `attendance` (
  `id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `class_id` int(11) NOT NULL,
  `subject_id` int(11) DEFAULT NULL,
  `date` date NOT NULL,
  `time_period` enum('morning','afternoon','full_day') DEFAULT 'full_day',
  `status` enum('present','absent','late','excused') NOT NULL,
  `notes` text DEFAULT NULL,
  `teacher_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `remarks` varchar(50) CHARACTER SET utf8 COLLATE utf8_general_nopad_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `attendance`
--

INSERT INTO `attendance` (`id`, `student_id`, `class_id`, `subject_id`, `date`, `time_period`, `status`, `notes`, `teacher_id`, `created_at`, `updated_at`, `remarks`) VALUES
(3, 1, 1, NULL, '2025-09-16', 'full_day', 'present', NULL, 1, '2025-09-16 12:35:38', '2025-09-16 12:35:38', 'Very Punctual'),
(4, 1, 1, NULL, '2025-09-18', 'full_day', 'absent', NULL, 1, '2025-09-18 09:04:59', '2025-09-18 09:04:59', ''),
(5, 2, 1, NULL, '2025-09-18', 'full_day', 'present', NULL, 1, '2025-09-18 09:04:59', '2025-09-18 09:04:59', ''),
(6, 1, 1, NULL, '2025-09-25', 'full_day', 'present', NULL, 1, '2025-09-25 18:34:25', '2025-09-25 18:34:25', ''),
(7, 3, 1, NULL, '2025-09-25', 'full_day', 'present', NULL, 1, '2025-09-25 18:34:25', '2025-09-25 18:34:25', '');

-- --------------------------------------------------------

--
-- Table structure for table `calendar_events`
--

CREATE TABLE `calendar_events` (
  `id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `start_date` date NOT NULL,
  `end_date` date DEFAULT NULL,
  `event_type` enum('holiday','exam','event','meeting','deadline','other') NOT NULL DEFAULT 'event',
  `affected_grade` int(11) DEFAULT NULL,
  `affected_class` int(11) DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `calendar_events`
--

INSERT INTO `calendar_events` (`id`, `title`, `description`, `start_date`, `end_date`, `event_type`, `affected_grade`, `affected_class`, `created_by`, `created_at`, `updated_at`) VALUES
(1, 'First Day of School', 'Welcome back to school!', '2023-09-01', '2023-09-01', 'event', NULL, NULL, 1, '2025-08-29 09:12:17', '2025-08-29 09:12:17'),
(2, 'Fall Break', 'School closed for fall break', '2023-10-09', '2023-10-13', 'holiday', NULL, NULL, 1, '2025-08-29 09:12:17', '2025-08-29 09:12:17'),
(3, 'Mid-Term Exams', 'Mid-term examinations for all grades', '2023-10-23', '2023-10-27', 'exam', NULL, NULL, 1, '2025-08-29 09:12:17', '2025-08-29 09:12:17'),
(4, 'Parent-Teacher Conference', 'Meeting with parents to discuss student progress', '2023-11-03', '2023-11-03', 'meeting', NULL, NULL, 1, '2025-08-29 09:12:17', '2025-08-29 09:12:17'),
(5, 'Science Fair', 'Annual science fair competition', '2023-11-15', '2023-11-15', 'event', NULL, NULL, 1, '2025-08-29 09:12:17', '2025-08-29 09:12:17'),
(6, 'Thanksgiving Break', 'School closed for Thanksgiving', '2023-11-22', '2023-11-24', 'holiday', NULL, NULL, 1, '2025-08-29 09:12:17', '2025-08-29 09:12:17'),
(7, 'Winter Concert', 'Annual winter music concert', '2023-12-15', '2023-12-15', 'event', NULL, NULL, 1, '2025-08-29 09:12:17', '2025-08-29 09:12:17'),
(8, 'Winter Break', 'School closed for winter holidays', '2023-12-22', '2024-01-05', 'holiday', NULL, NULL, 1, '2025-08-29 09:12:17', '2025-08-29 09:12:17'),
(9, 'Project Deadline', 'Final date to submit science projects', '2024-01-12', '2024-01-12', 'deadline', 10, NULL, 1, '2025-08-29 09:12:17', '2025-08-29 09:12:17'),
(10, 'Math Olympiad', 'Regional math competition for selected students', '2024-01-20', '2024-01-20', 'event', NULL, NULL, 1, '2025-08-29 09:12:17', '2025-08-29 09:12:17'),
(13, 'GO STAND', 'LOCK DOWN', '2025-09-26', '2025-09-27', 'other', NULL, NULL, 1, '2025-09-25 12:35:28', '2025-09-25 12:35:28');

-- --------------------------------------------------------

--
-- Stand-in structure for view `calendar_events_view`
-- (See below for the actual view)
--
CREATE TABLE `calendar_events_view` (
`id` int(11)
,`title` varchar(255)
,`description` text
,`start_date` date
,`end_date` date
,`event_type` enum('holiday','exam','event','meeting','deadline','other')
,`affected_grade` int(11)
,`affected_class` int(11)
,`created_by` int(11)
,`created_at` timestamp
,`updated_at` timestamp
,`first_name` varchar(50)
,`last_name` varchar(50)
,`class_name` varchar(100)
,`grade_level` varchar(10)
);

-- --------------------------------------------------------

--
-- Table structure for table `classes`
--

CREATE TABLE `classes` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `grade_level` varchar(10) NOT NULL,
  `section` varchar(10) NOT NULL,
  `room` varchar(20) DEFAULT NULL,
  `academic_year` varchar(20) DEFAULT NULL,
  `teacher_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `classes`
--

INSERT INTO `classes` (`id`, `name`, `grade_level`, `section`, `room`, `academic_year`, `teacher_id`, `created_at`, `updated_at`) VALUES
(1, 'Form1', '1', 'A', '1', '2025-2026', 1, '2025-09-09 19:11:29', '2025-09-15 22:02:15'),
(6, 'Form2', '2', 'A', '2', '2025-2026', 1, '2025-09-15 22:22:48', '2025-09-16 14:02:59');

-- --------------------------------------------------------

--
-- Table structure for table `class_students`
--

CREATE TABLE `class_students` (
  `id` int(11) NOT NULL,
  `class_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `is_current` tinyint(1) DEFAULT 1,
  `enrolled_date` date DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `class_students`
--

INSERT INTO `class_students` (`id`, `class_id`, `student_id`, `is_current`, `enrolled_date`, `created_at`) VALUES
(1, 1, 1, 1, NULL, '2025-09-16 07:14:32'),
(3, 6, 2, 1, NULL, '2025-09-18 08:54:38'),
(4, 1, 3, 1, NULL, '2025-09-18 13:38:41');

-- --------------------------------------------------------

--
-- Table structure for table `class_subjects`
--

CREATE TABLE `class_subjects` (
  `id` int(11) NOT NULL,
  `class_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Stand-in structure for view `class_timetable_view`
-- (See below for the actual view)
--
CREATE TABLE `class_timetable_view` (
`id` int(11)
,`class_name` varchar(100)
,`grade_level` varchar(10)
,`section` varchar(10)
,`subject_name` varchar(100)
,`subject_code` varchar(20)
,`teacher_first_name` varchar(50)
,`teacher_last_name` varchar(50)
,`day_of_week` enum('Monday','Tuesday','Wednesday','Thursday','Friday','Saturday')
,`start_time_formatted` varchar(8)
,`end_time_formatted` varchar(8)
,`room` varchar(50)
);

-- --------------------------------------------------------

--
-- Table structure for table `marks`
--

CREATE TABLE `marks` (
  `id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `class_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `teacher_id` int(11) NOT NULL,
  `exam_type` varchar(50) DEFAULT 'Exam',
  `term` tinyint(4) DEFAULT 1,
  `marks_obtained` decimal(5,2) NOT NULL,
  `max_marks` decimal(5,2) NOT NULL,
  `grade` varchar(5) DEFAULT NULL,
  `comments` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `marks`
--

INSERT INTO `marks` (`id`, `student_id`, `class_id`, `subject_id`, `teacher_id`, `exam_type`, `term`, `marks_obtained`, `max_marks`, `grade`, `comments`, `created_at`, `updated_at`) VALUES
(1, 1, 1, 6, 1, 'Quiz', 1, 29.00, 30.00, NULL, 'Excellent', '2025-09-16 07:58:37', '2025-09-16 07:58:37'),
(2, 1, 1, 6, 1, 'Midterm', 2, 20.00, 50.00, NULL, 'sit Up', '2025-09-18 08:57:13', '2025-09-18 08:57:13'),
(3, 2, 1, 6, 1, 'Midterm', 2, 35.00, 50.00, NULL, 'Good', '2025-09-18 08:57:14', '2025-09-18 08:57:14'),
(4, 3, 6, 7, 1, 'Final', 1, 10.00, 50.00, NULL, 'Poor', '2025-09-18 15:24:47', '2025-09-18 15:24:47');

-- --------------------------------------------------------

--
-- Table structure for table `messages`
--

CREATE TABLE `messages` (
  `id` int(11) NOT NULL,
  `sender_id` int(11) NOT NULL,
  `receiver_id` int(11) NOT NULL,
  `subject` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `messages`
--

INSERT INTO `messages` (`id`, `sender_id`, `receiver_id`, `subject`, `message`, `is_read`, `created_at`) VALUES
(1, 4, 3, 'Message from Brayan Moses', 'Hello Sir', 1, '2025-09-15 23:22:31'),
(2, 3, 4, 'Message from Prof EMC', 'How are you', 1, '2025-09-15 23:31:13'),
(3, 4, 3, 'Message from Brayan Moses', 'i\'m  fine sir and you', 1, '2025-09-15 23:36:48'),
(9, 3, 4, 'Message from Prof EMC', 'i\'m good. Hope you did my assignment', 0, '2025-09-18 07:10:15'),
(12, 1, 4, 'Message from Precious Archimedes', 'Come to my office now', 1, '2025-09-18 17:17:57'),
(13, 4, 1, 'Message from Brayan Moses', 'Ok sir', 1, '2025-09-18 17:18:59'),
(14, 4, 1, 'Message from Brayan Moses', 'Ok sir', 1, '2025-09-18 17:19:12'),
(15, 6, 3, 'Message from Tarshi Williams', 'hello sir', 1, '2025-09-25 12:26:35'),
(16, 3, 6, 'Message from Prof EMC', 'hi', 0, '2025-09-25 12:27:36'),
(17, 1, 4, 'Message from Precious Archimedes', 'good morning sir', 0, '2025-10-06 06:56:25');

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` int(11) NOT NULL,
  `recipient_id` int(11) DEFAULT NULL,
  `sender_id` int(11) DEFAULT NULL,
  `user_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `type` enum('info','warning','success','error') DEFAULT 'info',
  `is_read` tinyint(1) DEFAULT 0,
  `related_url` varchar(500) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `notifications`
--

INSERT INTO `notifications` (`id`, `recipient_id`, `sender_id`, `user_id`, `title`, `message`, `type`, `is_read`, `related_url`, `created_at`) VALUES
(20, 3, 1, 1, 'System Maintenance Notice', 'The system will be down for maintenance on Saturday from 10 PM to 2 AM. Please save your work beforehand.', '', 1, NULL, '2025-09-15 23:14:10'),
(31, 5, 3, 3, 'Report Card Update Notice', 'Report Cards will be updated  on Saturday from 10 PM to 2 AM. Thank You.', '', 0, NULL, '2025-09-16 08:13:17'),
(37, NULL, 1, 4, 'New Message from Precious Archimedes', 'Come to my office now', '', 0, NULL, '2025-09-18 17:17:57'),
(40, NULL, 6, 3, 'New Message from Tarshi Williams', 'hello sir', '', 0, NULL, '2025-09-25 12:26:35');

-- --------------------------------------------------------

--
-- Table structure for table `parent_student`
--

CREATE TABLE `parent_student` (
  `id` int(11) NOT NULL,
  `parent_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `relationship` varchar(50) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `payments`
--

CREATE TABLE `payments` (
  `id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `description` varchar(255) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `due_date` date NOT NULL,
  `status` enum('pending','paid','overdue') DEFAULT 'pending',
  `payment_method` varchar(50) DEFAULT NULL,
  `transaction_id` varchar(100) DEFAULT NULL,
  `payment_date` date DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `payments`
--

INSERT INTO `payments` (`id`, `student_id`, `description`, `amount`, `due_date`, `status`, `payment_method`, `transaction_id`, `payment_date`, `created_at`, `updated_at`) VALUES
(2, 1, 'Fee Payment', 12000.00, '2025-09-18', 'pending', NULL, NULL, NULL, '2025-09-18 09:26:47', '2025-09-18 09:26:47'),
(3, 2, 'Fee Payment', 23000.00, '2025-09-17', 'paid', '', '', '2025-09-18', '2025-09-18 09:27:54', '2025-09-18 09:28:09'),
(4, 3, 'Fee Payment', 399000.00, '2025-09-18', 'paid', '', '', '2025-09-18', '2025-09-18 15:59:39', '2025-09-18 15:59:55');

-- --------------------------------------------------------

--
-- Table structure for table `remember_tokens`
--

CREATE TABLE `remember_tokens` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `token` varchar(255) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `settings`
--

CREATE TABLE `settings` (
  `name` varchar(100) NOT NULL,
  `value` text NOT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `settings`
--

INSERT INTO `settings` (`name`, `value`, `updated_at`) VALUES
('academic_year', '2023-2024', '2025-08-28 21:55:44'),
('current_term', '2nd Term 2023', '2025-08-28 21:55:44'),
('school_address', '', '2025-08-28 21:55:44'),
('school_email', '', '2025-08-28 21:55:44'),
('school_motto', 'Excellence Through Knowledge', '2025-08-28 21:55:44'),
('school_name', 'Archimedes School', '2025-08-28 21:55:44'),
('school_phone', '', '2025-08-28 21:55:44');

-- --------------------------------------------------------

--
-- Table structure for table `staff`
--

CREATE TABLE `staff` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `staff_id` varchar(20) NOT NULL,
  `department` varchar(50) DEFAULT NULL,
  `position` varchar(50) DEFAULT NULL,
  `hire_date` date DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `staff`
--

INSERT INTO `staff` (`id`, `user_id`, `staff_id`, `department`, `position`, `hire_date`, `created_at`, `updated_at`) VALUES
(1, 3, 'STF0003', 'General', 'Teacher', '2025-08-28', '2025-08-28 22:29:15', '2025-08-28 22:29:15');

-- --------------------------------------------------------

--
-- Table structure for table `students`
--

CREATE TABLE `students` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `matricle_number` varchar(20) NOT NULL,
  `class` varchar(50) DEFAULT NULL,
  `class_id` int(11) DEFAULT NULL,
  `date_of_birth` date DEFAULT NULL,
  `parent_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `students`
--

INSERT INTO `students` (`id`, `user_id`, `matricle_number`, `class`, `class_id`, `date_of_birth`, `parent_id`, `created_at`, `updated_at`) VALUES
(1, 4, 'STU20250004', 'Form1', NULL, '2001-09-29', 5, '2025-08-28 22:56:54', '2025-09-16 07:14:32'),
(2, 6, 'STU20250006', 'Not assigned', NULL, '2000-09-21', 5, '2025-09-18 08:52:52', '2025-09-18 08:54:38'),
(3, 7, 'STU20250007', NULL, NULL, '1990-09-09', 8, '2025-09-18 13:38:41', '2025-09-18 15:22:49'),
(4, 10, 'STU20250010', 'Not assigned', NULL, NULL, NULL, '2025-09-25 12:24:17', '2025-09-25 12:24:17');

-- --------------------------------------------------------

--
-- Table structure for table `subjects`
--

CREATE TABLE `subjects` (
  `id` int(11) NOT NULL,
  `subject_code` varchar(20) NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `subjects`
--

INSERT INTO `subjects` (`id`, `subject_code`, `name`, `description`, `created_at`, `updated_at`) VALUES
(6, 'ENG MATHS101', 'Engineering Maths', '', '2025-09-09 19:19:38', '2025-09-09 19:19:38'),
(7, 'NETWORKS0012', 'Data Communication', '', '2025-09-15 22:25:10', '2025-09-15 22:25:10');

-- --------------------------------------------------------

--
-- Stand-in structure for view `teacher_schedule_view`
-- (See below for the actual view)
--
CREATE TABLE `teacher_schedule_view` (
`id` int(11)
,`first_name` varchar(50)
,`last_name` varchar(50)
,`staff_id` varchar(20)
,`class_name` varchar(100)
,`grade_level` varchar(10)
,`subject_name` varchar(100)
,`day_of_week` enum('Monday','Tuesday','Wednesday','Thursday','Friday','Saturday')
,`start_time` time
,`end_time` time
,`room` varchar(50)
);

-- --------------------------------------------------------

--
-- Table structure for table `teacher_subjects`
--

CREATE TABLE `teacher_subjects` (
  `id` int(11) NOT NULL,
  `teacher_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `class_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `teacher_subjects`
--

INSERT INTO `teacher_subjects` (`id`, `teacher_id`, `subject_id`, `class_id`, `created_at`) VALUES
(4, 1, 7, 6, '2025-09-15 22:29:48'),
(5, 1, 6, 1, '2025-09-16 14:02:38'),
(6, 1, 7, 1, '2025-09-16 14:03:56'),
(7, 1, 6, 6, '2025-09-16 14:04:20');

-- --------------------------------------------------------

--
-- Table structure for table `timetable`
--

CREATE TABLE `timetable` (
  `id` int(11) NOT NULL,
  `class_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `teacher_id` int(11) NOT NULL,
  `day_of_week` enum('Monday','Tuesday','Wednesday','Thursday','Friday','Saturday') NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `room` varchar(50) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `timetable`
--

INSERT INTO `timetable` (`id`, `class_id`, `subject_id`, `teacher_id`, `day_of_week`, `start_time`, `end_time`, `room`, `created_at`, `updated_at`) VALUES
(5, 1, 7, 1, 'Monday', '08:00:00', '10:00:00', '1', '2025-09-25 13:06:21', '2025-09-25 13:06:21'),
(6, 1, 6, 1, 'Monday', '10:00:00', '12:00:00', '1', '2025-09-25 18:30:20', '2025-09-25 18:30:20');

-- --------------------------------------------------------

--
-- Stand-in structure for view `timetable_view`
-- (See below for the actual view)
--
CREATE TABLE `timetable_view` (
`id` int(11)
,`class_id` int(11)
,`class_name` varchar(100)
,`grade_level` varchar(10)
,`section` varchar(10)
,`subject_id` int(11)
,`subject_name` varchar(100)
,`subject_code` varchar(20)
,`teacher_id` int(11)
,`teacher_first_name` varchar(50)
,`teacher_last_name` varchar(50)
,`staff_id` varchar(20)
,`day_of_week` enum('Monday','Tuesday','Wednesday','Thursday','Friday','Saturday')
,`start_time` time
,`end_time` time
,`room` varchar(50)
,`created_at` timestamp
,`updated_at` timestamp
);

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `email` varchar(100) NOT NULL,
  `first_name` varchar(50) NOT NULL,
  `last_name` varchar(50) NOT NULL,
  `role` enum('student','staff','parent','admin') DEFAULT 'student',
  `profile_image` varchar(255) DEFAULT 'default.png',
  `is_active` tinyint(1) DEFAULT 1,
  `is_approved` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `username`, `password`, `email`, `first_name`, `last_name`, `role`, `profile_image`, `is_active`, `is_approved`, `created_at`, `updated_at`) VALUES
(1, 'admin', '$2y$10$slpa5ql3Oy54ytsBa35/d.rHNLpU.fxhBoMCy/cFMUcg3eVGc1kZ.', 'admin@archimedesschool.edu', 'Precious', 'Archimedes', 'admin', '20250924_1757_Oxblood Suit Transformation_remix_01k5yad8z0ergtaphb5s7p3t1v.png', 1, 1, '2025-08-28 21:57:49', '2025-09-24 18:04:44'),
(3, 'emc', '$2y$10$w2L4j.U1feK78BqwTcNaHuy0Mx0CemwORnFszjbTg0cQbLGlwkW7q', 'hgfd@gmail.com', 'Prof', 'EMC', 'staff', 'default.png', 1, 1, '2025-08-28 22:28:03', '2025-08-28 22:28:17'),
(4, 'student', '$2y$10$3BCUsxk9JAs5fLbEWcprjOl2CmX6krh8Lxjz8HVS8kF8dcz0/18bi', 'brayan@gmail.com', 'Brayan', 'Moses', 'student', 'default.png', 1, 1, '2025-08-28 22:56:06', '2025-08-28 22:56:28'),
(5, 'parent', '$2y$10$5/0Zbol5O.jRrnjRP9DS7eAuMqX0qFr3MQmvjRQIeO5AfV5ATNZQq', 'parent@archimedesschool.edu', 'Johnson', 'Moses', 'parent', 'default.png', 1, 1, '2025-08-29 07:45:00', '2025-08-29 07:47:03'),
(6, 'Williams', '$2y$10$EgW4VU7K1jEtGBS18QnZGe.cBIZmtENak7xYtkPSTe6K8PqG0JLRy', 'tarshi237@gmail.com', 'Tarshi', 'Williams', 'student', 'default.png', 1, 1, '2025-09-18 08:51:28', '2025-09-18 08:52:32'),
(7, 'kimbi', '$2y$10$NOeZCB.utICbwgHQaw7PsOsfBrpjN6XYw5qMptaMic7PJQOIuuA9C', 'fghj@gmail.com', 'Kimbi', 'Denis', 'student', 'default.png', 1, 1, '2025-09-18 13:20:06', '2025-09-18 13:34:23'),
(8, 'parent1', '$2y$10$qRpjmwj.jfYZEAjKhiQqAu6RkyC3omkVwNkUiL/12W73Ufa.z2q.m', 'archimi237@gmail.com', 'Archimi', 'Johnson', 'parent', 'default.png', 1, 1, '2025-09-18 15:21:38', '2025-09-18 15:22:16'),
(10, 'ramsey', '$2y$10$83kK35S0UCuB.DwtuAMlAehJK8p8ZckGVmuz38ttJM3QMkPgrNGxC', 'ramsey@gmail.com', 'Fon', 'Ramsey', 'student', 'default.png', 1, 1, '2025-09-25 12:23:30', '2025-09-25 12:24:00');

-- --------------------------------------------------------

--
-- Structure for view `calendar_events_view`
--
DROP TABLE IF EXISTS `calendar_events_view`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `calendar_events_view`  AS SELECT `ce`.`id` AS `id`, `ce`.`title` AS `title`, `ce`.`description` AS `description`, `ce`.`start_date` AS `start_date`, `ce`.`end_date` AS `end_date`, `ce`.`event_type` AS `event_type`, `ce`.`affected_grade` AS `affected_grade`, `ce`.`affected_class` AS `affected_class`, `ce`.`created_by` AS `created_by`, `ce`.`created_at` AS `created_at`, `ce`.`updated_at` AS `updated_at`, `u`.`first_name` AS `first_name`, `u`.`last_name` AS `last_name`, `c`.`name` AS `class_name`, `c`.`grade_level` AS `grade_level` FROM ((`calendar_events` `ce` left join `users` `u` on(`ce`.`created_by` = `u`.`id`)) left join `classes` `c` on(`ce`.`affected_class` = `c`.`id`)) ORDER BY `ce`.`start_date` ASC, `ce`.`title` ASC ;

-- --------------------------------------------------------

--
-- Structure for view `class_timetable_view`
--
DROP TABLE IF EXISTS `class_timetable_view`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `class_timetable_view`  AS SELECT `t`.`id` AS `id`, `c`.`name` AS `class_name`, `c`.`grade_level` AS `grade_level`, `c`.`section` AS `section`, `s`.`name` AS `subject_name`, `s`.`subject_code` AS `subject_code`, `u`.`first_name` AS `teacher_first_name`, `u`.`last_name` AS `teacher_last_name`, `t`.`day_of_week` AS `day_of_week`, date_format(`t`.`start_time`,'%h:%i %p') AS `start_time_formatted`, date_format(`t`.`end_time`,'%h:%i %p') AS `end_time_formatted`, `t`.`room` AS `room` FROM ((((`timetable` `t` join `classes` `c` on(`t`.`class_id` = `c`.`id`)) join `subjects` `s` on(`t`.`subject_id` = `s`.`id`)) join `staff` `st` on(`t`.`teacher_id` = `st`.`id`)) join `users` `u` on(`st`.`user_id` = `u`.`id`)) ORDER BY field(`t`.`day_of_week`,'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday') ASC, `t`.`start_time` ASC ;

-- --------------------------------------------------------

--
-- Structure for view `teacher_schedule_view`
--
DROP TABLE IF EXISTS `teacher_schedule_view`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `teacher_schedule_view`  AS SELECT `t`.`id` AS `id`, `u`.`first_name` AS `first_name`, `u`.`last_name` AS `last_name`, `st`.`staff_id` AS `staff_id`, `c`.`name` AS `class_name`, `c`.`grade_level` AS `grade_level`, `s`.`name` AS `subject_name`, `t`.`day_of_week` AS `day_of_week`, `t`.`start_time` AS `start_time`, `t`.`end_time` AS `end_time`, `t`.`room` AS `room` FROM ((((`timetable` `t` join `staff` `st` on(`t`.`teacher_id` = `st`.`id`)) join `users` `u` on(`st`.`user_id` = `u`.`id`)) join `classes` `c` on(`t`.`class_id` = `c`.`id`)) join `subjects` `s` on(`t`.`subject_id` = `s`.`id`)) ORDER BY `u`.`last_name` ASC, `u`.`first_name` ASC, `t`.`day_of_week` ASC, `t`.`start_time` ASC ;

-- --------------------------------------------------------

--
-- Structure for view `timetable_view`
--
DROP TABLE IF EXISTS `timetable_view`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `timetable_view`  AS SELECT `t`.`id` AS `id`, `t`.`class_id` AS `class_id`, `c`.`name` AS `class_name`, `c`.`grade_level` AS `grade_level`, `c`.`section` AS `section`, `t`.`subject_id` AS `subject_id`, `s`.`name` AS `subject_name`, `s`.`subject_code` AS `subject_code`, `t`.`teacher_id` AS `teacher_id`, `u`.`first_name` AS `teacher_first_name`, `u`.`last_name` AS `teacher_last_name`, `st`.`staff_id` AS `staff_id`, `t`.`day_of_week` AS `day_of_week`, `t`.`start_time` AS `start_time`, `t`.`end_time` AS `end_time`, `t`.`room` AS `room`, `t`.`created_at` AS `created_at`, `t`.`updated_at` AS `updated_at` FROM ((((`timetable` `t` join `classes` `c` on(`t`.`class_id` = `c`.`id`)) join `subjects` `s` on(`t`.`subject_id` = `s`.`id`)) join `staff` `st` on(`t`.`teacher_id` = `st`.`id`)) join `users` `u` on(`st`.`user_id` = `u`.`id`)) ORDER BY `t`.`day_of_week` ASC, `t`.`start_time` ASC ;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `attendance`
--
ALTER TABLE `attendance`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_attendance_record` (`student_id`,`class_id`,`date`,`time_period`),
  ADD KEY `subject_id` (`subject_id`),
  ADD KEY `teacher_id` (`teacher_id`),
  ADD KEY `idx_attendance_student_date` (`student_id`,`date`),
  ADD KEY `idx_attendance_class_date` (`class_id`,`date`);

--
-- Indexes for table `calendar_events`
--
ALTER TABLE `calendar_events`
  ADD PRIMARY KEY (`id`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_calendar_events_date` (`start_date`,`end_date`),
  ADD KEY `idx_calendar_events_type` (`event_type`),
  ADD KEY `idx_calendar_events_grade` (`affected_grade`),
  ADD KEY `idx_calendar_events_class` (`affected_class`);

--
-- Indexes for table `classes`
--
ALTER TABLE `classes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_class` (`name`,`grade_level`,`section`,`academic_year`),
  ADD KEY `idx_classes_teacher` (`teacher_id`);

--
-- Indexes for table `class_students`
--
ALTER TABLE `class_students`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_class_student` (`class_id`,`student_id`),
  ADD KEY `idx_class_students_class` (`class_id`),
  ADD KEY `idx_class_students_student` (`student_id`),
  ADD KEY `idx_class_students_current` (`is_current`);

--
-- Indexes for table `class_subjects`
--
ALTER TABLE `class_subjects`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_class_subject` (`class_id`,`subject_id`),
  ADD KEY `subject_id` (`subject_id`);

--
-- Indexes for table `marks`
--
ALTER TABLE `marks`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_student_assessment` (`student_id`,`class_id`,`subject_id`,`exam_type`,`term`),
  ADD KEY `subject_id` (`subject_id`),
  ADD KEY `teacher_id` (`teacher_id`),
  ADD KEY `idx_marks_student_subject` (`student_id`,`subject_id`),
  ADD KEY `idx_marks_class_subject` (`class_id`,`subject_id`);

--
-- Indexes for table `messages`
--
ALTER TABLE `messages`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_messages_receiver` (`receiver_id`,`is_read`),
  ADD KEY `idx_messages_sender` (`sender_id`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_notifications_user` (`user_id`,`is_read`),
  ADD KEY `sender_id` (`sender_id`),
  ADD KEY `recipient_id` (`recipient_id`);

--
-- Indexes for table `parent_student`
--
ALTER TABLE `parent_student`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_parent_student` (`parent_id`,`student_id`),
  ADD KEY `student_id` (`student_id`);

--
-- Indexes for table `payments`
--
ALTER TABLE `payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `student_id` (`student_id`);

--
-- Indexes for table `remember_tokens`
--
ALTER TABLE `remember_tokens`
  ADD PRIMARY KEY (`id`),
  ADD KEY `token` (`token`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `settings`
--
ALTER TABLE `settings`
  ADD PRIMARY KEY (`name`);

--
-- Indexes for table `staff`
--
ALTER TABLE `staff`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `staff_id` (`staff_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `students`
--
ALTER TABLE `students`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `matricle_number` (`matricle_number`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `parent_id` (`parent_id`),
  ADD KEY `fk_student_class` (`class_id`);

--
-- Indexes for table `subjects`
--
ALTER TABLE `subjects`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `subject_code` (`subject_code`);

--
-- Indexes for table `teacher_subjects`
--
ALTER TABLE `teacher_subjects`
  ADD PRIMARY KEY (`id`),
  ADD KEY `teacher_id` (`teacher_id`),
  ADD KEY `subject_id` (`subject_id`),
  ADD KEY `class_id` (`class_id`);

--
-- Indexes for table `timetable`
--
ALTER TABLE `timetable`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_class_time` (`class_id`,`day_of_week`,`start_time`,`end_time`),
  ADD UNIQUE KEY `unique_teacher_time` (`teacher_id`,`day_of_week`,`start_time`,`end_time`),
  ADD KEY `subject_id` (`subject_id`),
  ADD KEY `idx_timetable_class` (`class_id`),
  ADD KEY `idx_timetable_teacher` (`teacher_id`),
  ADD KEY `idx_timetable_day` (`day_of_week`),
  ADD KEY `idx_timetable_time` (`start_time`,`end_time`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `attendance`
--
ALTER TABLE `attendance`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `calendar_events`
--
ALTER TABLE `calendar_events`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `classes`
--
ALTER TABLE `classes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `class_students`
--
ALTER TABLE `class_students`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `class_subjects`
--
ALTER TABLE `class_subjects`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT for table `marks`
--
ALTER TABLE `marks`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `messages`
--
ALTER TABLE `messages`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=43;

--
-- AUTO_INCREMENT for table `parent_student`
--
ALTER TABLE `parent_student`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `payments`
--
ALTER TABLE `payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `remember_tokens`
--
ALTER TABLE `remember_tokens`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `staff`
--
ALTER TABLE `staff`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `students`
--
ALTER TABLE `students`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `subjects`
--
ALTER TABLE `subjects`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `teacher_subjects`
--
ALTER TABLE `teacher_subjects`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `timetable`
--
ALTER TABLE `timetable`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `attendance`
--
ALTER TABLE `attendance`
  ADD CONSTRAINT `attendance_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `attendance_ibfk_2` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `attendance_ibfk_3` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `attendance_ibfk_4` FOREIGN KEY (`teacher_id`) REFERENCES `staff` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `calendar_events`
--
ALTER TABLE `calendar_events`
  ADD CONSTRAINT `calendar_events_ibfk_1` FOREIGN KEY (`affected_class`) REFERENCES `classes` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `calendar_events_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `classes`
--
ALTER TABLE `classes`
  ADD CONSTRAINT `fk_class_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `staff` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `class_students`
--
ALTER TABLE `class_students`
  ADD CONSTRAINT `class_students_ibfk_1` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `class_students_ibfk_2` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `class_subjects`
--
ALTER TABLE `class_subjects`
  ADD CONSTRAINT `class_subjects_ibfk_1` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `class_subjects_ibfk_2` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `marks`
--
ALTER TABLE `marks`
  ADD CONSTRAINT `marks_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `marks_ibfk_2` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `marks_ibfk_3` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `marks_ibfk_4` FOREIGN KEY (`teacher_id`) REFERENCES `staff` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `messages`
--
ALTER TABLE `messages`
  ADD CONSTRAINT `messages_ibfk_1` FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `messages_ibfk_2` FOREIGN KEY (`receiver_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `fk_notifications_recipient` FOREIGN KEY (`recipient_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_notifications_sender` FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `notifications_ibfk_2` FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `notifications_ibfk_3` FOREIGN KEY (`recipient_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `parent_student`
--
ALTER TABLE `parent_student`
  ADD CONSTRAINT `parent_student_ibfk_1` FOREIGN KEY (`parent_id`) REFERENCES `parents` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `parent_student_ibfk_2` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `payments`
--
ALTER TABLE `payments`
  ADD CONSTRAINT `payments_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `remember_tokens`
--
ALTER TABLE `remember_tokens`
  ADD CONSTRAINT `remember_tokens_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `staff`
--
ALTER TABLE `staff`
  ADD CONSTRAINT `staff_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `students`
--
ALTER TABLE `students`
  ADD CONSTRAINT `fk_student_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `students_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `students_ibfk_2` FOREIGN KEY (`parent_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `teacher_subjects`
--
ALTER TABLE `teacher_subjects`
  ADD CONSTRAINT `teacher_subjects_ibfk_1` FOREIGN KEY (`teacher_id`) REFERENCES `staff` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `teacher_subjects_ibfk_2` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `teacher_subjects_ibfk_3` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `timetable`
--
ALTER TABLE `timetable`
  ADD CONSTRAINT `timetable_ibfk_1` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `timetable_ibfk_2` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `timetable_ibfk_3` FOREIGN KEY (`teacher_id`) REFERENCES `staff` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
