-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 11, 2026 at 05:26 AM
-- Server version: 10.11.19-MariaDB
-- PHP Version: 8.3.37

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `kosans`
--

-- --------------------------------------------------------

--
-- Table structure for table `admin`
--

CREATE TABLE `admin` (
  `id_admin` varchar(50) NOT NULL,
  `nama` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `admin`
--

INSERT INTO `admin` (`id_admin`, `nama`, `username`, `password`, `created_at`) VALUES
('ADM-001', 'admin1', 'admin1', '$2y$10$Jkia38LqfIh4QV0Bu3ciuuAgD20aDxsED7qs9S5ruQb8TbKlovzcK', '2026-12-01 15:44:46'),
('ADM-002', 'admin2', 'admin2', '$2y$10$Jkia38LqfIh4QV0Bu3ciuuAgD20aDxsED7qs9S5ruQb8TbKlovzcK', '2026-12-04 08:57:02'),
('ADM-003', 'admin3', 'admin3', '$2y$10$Jkia38LqfIh4QV0Bu3ciuuAgD20aDxsED7qs9S5ruQb8TbKlovzcK', '2026-12-04 08:57:02');

-- --------------------------------------------------------

--
-- Table structure for table `cicilan_idempotensi`
--

CREATE TABLE `cicilan_idempotensi` (
  `idempotency_key` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `aksi` varchar(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `aktor_role` enum('penghuni','admin') NOT NULL,
  `aktor_id` varchar(50) NOT NULL,
  `payload_sha256` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `resource_id` varchar(50) NOT NULL,
  `dibuat_pada` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `cicilan_idempotensi`
--

INSERT INTO `cicilan_idempotensi` (`idempotency_key`, `aksi`, `aktor_role`, `aktor_id`, `payload_sha256`, `resource_id`, `dibuat_pada`) VALUES
('02452242-51f2-444e-bfc7-9c8650bb0e84', 'approve_installment', 'admin', 'ADM-001', '1147a4a6d144f36954da18a6c42b56559d483140ff7a9052ea02794f070f216b', 'CIC001', '2026-12-09 19:22:45'),
('c5232335-883d-44f9-b4f4-f4101705342e', 'report_payment', 'penghuni', 'KS-67fa1d2b66215c220b9651e7ca5de7ee', '14367860a824fd87bd9ceb8f6b961141119dd39f03a2cc2e09f12ac1e621edda', 'TAG010', '2026-12-09 19:28:40'),
('d1a3b7f1-d10c-493d-a676-1b0b6f98ad15', 'report_payment', 'penghuni', 'KS-67fa1d2b66215c220b9651e7ca5de7ee', 'fea4436915548e8145c78723ac30889be7b70e264d957c38b1b89d1acf5aac41', 'TAG011', '2026-12-09 19:28:35'),
('e44d372c-f841-4efe-810c-5de9ad2acbeb', 'request', 'penghuni', 'KS-67fa1d2b66215c220b9651e7ca5de7ee', '73e90811931239b7ef2697bf47697d4212438754cd1cd88d4b430425d368eca3', 'CIC001', '2026-12-09 19:16:16');

--
-- Triggers `cicilan_idempotensi`
--
DELIMITER $$
CREATE TRIGGER `trg_cicilan_idempotensi_no_delete` BEFORE DELETE ON `cicilan_idempotensi` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Catatan idempotensi cicilan tidak dapat dihapus.'
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_cicilan_idempotensi_no_update` BEFORE UPDATE ON `cicilan_idempotensi` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Catatan idempotensi cicilan tidak dapat diubah.'
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `cicilan_jadwal`
--

CREATE TABLE `cicilan_jadwal` (
  `id_jadwal` bigint(20) UNSIGNED NOT NULL,
  `id_pengajuan` varchar(50) NOT NULL,
  `id_usulan` bigint(20) UNSIGNED NOT NULL,
  `id_pembayaran_induk` varchar(50) NOT NULL,
  `nomor_cicilan` smallint(5) UNSIGNED NOT NULL,
  `periode` varchar(50) NOT NULL,
  `nominal` int(10) UNSIGNED NOT NULL,
  `jatuh_tempo` date NOT NULL,
  `dibuat_pada` datetime NOT NULL DEFAULT current_timestamp()
) ;

--
-- Dumping data for table `cicilan_jadwal`
--

INSERT INTO `cicilan_jadwal` (`id_jadwal`, `id_pengajuan`, `id_usulan`, `id_pembayaran_induk`, `nomor_cicilan`, `periode`, `nominal`, `jatuh_tempo`, `dibuat_pada`) VALUES
(1, 'CIC001', 1, 'TAG009', 1, 'Desember 2026', 50000, '2026-12-20', '2026-12-09 19:22:45'),
(2, 'CIC001', 1, 'TAG009', 2, 'Desember 2026', 50000, '2026-12-31', '2026-12-09 19:22:45');

--
-- Triggers `cicilan_jadwal`
--
DELIMITER $$
CREATE TRIGGER `trg_cicilan_jadwal_no_delete` BEFORE DELETE ON `cicilan_jadwal` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Jadwal cicilan aktif tidak dapat dihapus.'
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_cicilan_jadwal_no_update` BEFORE UPDATE ON `cicilan_jadwal` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Jadwal cicilan aktif tidak dapat diubah.'
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `cicilan_pengajuan`
--

CREATE TABLE `cicilan_pengajuan` (
  `id_pengajuan` varchar(50) NOT NULL,
  `id_pembayaran_induk` varchar(50) NOT NULL,
  `id_customer` varchar(50) NOT NULL,
  `status` enum('Menunggu admin','Menunggu penghuni','Aktif','Ditolak','Selesai') NOT NULL,
  `revisi_aktif` int(10) UNSIGNED DEFAULT NULL,
  `dibuat_pada` datetime NOT NULL DEFAULT current_timestamp(),
  `diperbarui_pada` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `pembayaran_aktif` varchar(50) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `cicilan_pengajuan`
--

INSERT INTO `cicilan_pengajuan` (`id_pengajuan`, `id_pembayaran_induk`, `id_customer`, `status`, `revisi_aktif`, `dibuat_pada`, `diperbarui_pada`, `pembayaran_aktif`) VALUES
('CIC001', 'TAG009', 'KS-67fa1d2b66215c220b9651e7ca5de7ee', 'Selesai', 1, '2026-12-09 19:16:16', '2026-12-09 19:29:06', NULL);

--
-- Triggers `cicilan_pengajuan`
--
DELIMITER $$
CREATE TRIGGER `trg_cicilan_pengajuan_active_insert` BEFORE INSERT ON `cicilan_pengajuan` FOR EACH ROW BEGIN
    SET NEW.pembayaran_aktif = CASE
        WHEN NEW.status IN ('Menunggu admin', 'Menunggu penghuni', 'Aktif')
        THEN NEW.id_pembayaran_induk
        ELSE NULL
    END;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_cicilan_pengajuan_validate_update` BEFORE UPDATE ON `cicilan_pengajuan` FOR EACH ROW BEGIN
    IF OLD.revisi_aktif IS NOT NULL
        AND (NEW.revisi_aktif IS NULL OR NEW.revisi_aktif < OLD.revisi_aktif) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Revisi cicilan tidak boleh kembali ke versi lama.';
    END IF;
    IF OLD.status IN ('Ditolak', 'Selesai') AND NEW.status <> OLD.status THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Pengajuan cicilan yang sudah ditutup tidak dapat diaktifkan kembali.';
    END IF;
    IF OLD.status = 'Aktif' AND NEW.status NOT IN ('Aktif', 'Selesai') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Jadwal cicilan aktif tidak dapat dikembalikan ke status sebelumnya.';
    END IF;
    SET NEW.pembayaran_aktif = CASE
        WHEN NEW.status IN ('Menunggu admin', 'Menunggu penghuni', 'Aktif')
        THEN NEW.id_pembayaran_induk
        ELSE NULL
    END;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `cicilan_persetujuan`
--

CREATE TABLE `cicilan_persetujuan` (
  `id_persetujuan` bigint(20) UNSIGNED NOT NULL,
  `id_usulan` bigint(20) UNSIGNED NOT NULL,
  `pihak` enum('penghuni','admin') NOT NULL,
  `keputusan` enum('setuju','tolak') NOT NULL,
  `catatan` varchar(1000) DEFAULT NULL,
  `id_customer` varchar(50) DEFAULT NULL,
  `id_admin` varchar(50) DEFAULT NULL,
  `dicatat_pada` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `cicilan_persetujuan`
--

INSERT INTO `cicilan_persetujuan` (`id_persetujuan`, `id_usulan`, `pihak`, `keputusan`, `catatan`, `id_customer`, `id_admin`, `dicatat_pada`) VALUES
(1, 1, 'penghuni', 'setuju', NULL, 'KS-67fa1d2b66215c220b9651e7ca5de7ee', NULL, '2026-12-09 19:16:16'),
(2, 1, 'admin', 'setuju', NULL, NULL, 'ADM-001', '2026-12-09 19:22:45');

--
-- Triggers `cicilan_persetujuan`
--
DELIMITER $$
CREATE TRIGGER `trg_cicilan_persetujuan_no_delete` BEFORE DELETE ON `cicilan_persetujuan` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Riwayat persetujuan cicilan tidak dapat dihapus.'
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_cicilan_persetujuan_no_update` BEFORE UPDATE ON `cicilan_persetujuan` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Riwayat persetujuan cicilan tidak dapat diubah.'
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_cicilan_persetujuan_validate_actor` BEFORE INSERT ON `cicilan_persetujuan` FOR EACH ROW BEGIN
    IF (
        NEW.pihak = 'penghuni'
        AND (NEW.id_customer IS NULL OR NEW.id_admin IS NOT NULL)
    ) OR (
        NEW.pihak = 'admin'
        AND (NEW.id_admin IS NULL OR NEW.id_customer IS NOT NULL)
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Identitas pemberi persetujuan tidak sesuai dengan perannya.';
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `cicilan_usulan`
--

CREATE TABLE `cicilan_usulan` (
  `id_usulan` bigint(20) UNSIGNED NOT NULL,
  `id_pengajuan` varchar(50) NOT NULL,
  `nomor_revisi` int(10) UNSIGNED NOT NULL,
  `dibuat_oleh` enum('penghuni','admin') NOT NULL,
  `dibuat_pada` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `cicilan_usulan`
--

INSERT INTO `cicilan_usulan` (`id_usulan`, `id_pengajuan`, `nomor_revisi`, `dibuat_oleh`, `dibuat_pada`) VALUES
(1, 'CIC001', 1, 'penghuni', '2026-12-09 19:16:16');

--
-- Triggers `cicilan_usulan`
--
DELIMITER $$
CREATE TRIGGER `trg_cicilan_usulan_no_delete` BEFORE DELETE ON `cicilan_usulan` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Riwayat usulan cicilan tidak dapat dihapus.'
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_cicilan_usulan_no_update` BEFORE UPDATE ON `cicilan_usulan` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Revisi usulan cicilan tidak dapat diubah.'
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `cicilan_usulan_detail`
--

CREATE TABLE `cicilan_usulan_detail` (
  `id_usulan` bigint(20) UNSIGNED NOT NULL,
  `nomor_cicilan` smallint(5) UNSIGNED NOT NULL,
  `nominal` int(10) UNSIGNED NOT NULL,
  `jatuh_tempo` date NOT NULL
) ;

--
-- Dumping data for table `cicilan_usulan_detail`
--

INSERT INTO `cicilan_usulan_detail` (`id_usulan`, `nomor_cicilan`, `nominal`, `jatuh_tempo`) VALUES
(1, 1, 50000, '2026-12-20'),
(1, 2, 50000, '2026-12-31');

--
-- Triggers `cicilan_usulan_detail`
--
DELIMITER $$
CREATE TRIGGER `trg_cicilan_usulan_detail_no_delete` BEFORE DELETE ON `cicilan_usulan_detail` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rincian usulan cicilan tidak dapat dihapus.'
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_cicilan_usulan_detail_no_update` BEFORE UPDATE ON `cicilan_usulan_detail` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rincian usulan cicilan tidak dapat diubah.'
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `customer`
--

CREATE TABLE `customer` (
  `id_customer` varchar(50) NOT NULL,
  `nama` varchar(50) NOT NULL,
  `email` varchar(50) NOT NULL,
  `no_telepon` varchar(20) DEFAULT NULL,
  `username` varchar(50) DEFAULT NULL,
  `password` varchar(255) DEFAULT NULL,
  `password_change_required` tinyint(1) NOT NULL DEFAULT 0,
  `auth_version` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `foto_ktp` varchar(255) DEFAULT NULL,
  `file_perjanjian` varchar(255) DEFAULT NULL,
  `status_akun` varchar(20) DEFAULT 'Aktif'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `customer`
--

INSERT INTO `customer` (`id_customer`, `nama`, `email`, `no_telepon`, `username`, `password`, `password_change_required`, `auth_version`, `foto_ktp`, `file_perjanjian`, `status_akun`) VALUES
('KS-142549', 'budi', '', '1545465212', '1545465212', '$2y$10$X6Oypr0AeLZk4ojtBdurze0dD6wCkVDcjKeImtCbfOoyHROKc1F6y', 0, 0, NULL, NULL, 'Nonaktif'),
('KS-206872', 'jefri', '', '+6283142527416', '+6283142527416', '$2y$10$85mn5BHqyxoDRO4qQoTNv.LfXts4WaPu9iQbCoeddqPPNk8bvGnum', 0, 0, 'uploads/KTP_1796206872_536.jpg', 'uploads/AGR_1796206872_838.jpg', 'Aktif'),
('KS-210265', 'andre siarait', '', '088147021800', 'sirait', '$2y$10$5OlSDBca..L42Hz0m4g/1uuBz/UptElg9YNLLPLcbBKkSOSbJA946', 0, 0, 'uploads/KTP_1796210265_528.jpg', 'uploads/AGR_1796210265_744.jpg', 'Aktif'),
('KS-67fa1d2b66215c220b9651e7ca5de7ee', 'ilham', 'ilhampsht@gmail.com', '0891234567', 'ilham', '$2y$10$a4wE79xMR.YN9R95HeJOFOReUsKuL0fah.LPVpusPFONPZltR.iQC', 0, 2, 'uploads/90664886199d71e708a1ace39f2f1dd4.jpg', NULL, 'Aktif'),
('KS-9d815965bfc12ab6599614da653d4b5d', 'edwin', 'edwinimut@gmail.com', '0897654323456', 'edwin', '$2y$10$dpwC01hDa409NUV.4HZj3uU8vjVRv22U7otYWBJopF6FiRLXaWkDa', 0, 0, NULL, NULL, 'Nonaktif');

-- --------------------------------------------------------

--
-- Table structure for table `detail_sewa`
--

CREATE TABLE `detail_sewa` (
  `id_sewa` varchar(50) NOT NULL,
  `id_customer` varchar(50) NOT NULL,
  `id_kamar` varchar(50) NOT NULL,
  `status` varchar(50) NOT NULL,
  `tanggal_masuk` date NOT NULL,
  `tanggal_keluar` date NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `detail_sewa`
--

INSERT INTO `detail_sewa` (`id_sewa`, `id_customer`, `id_kamar`, `status`, `tanggal_masuk`, `tanggal_keluar`) VALUES
('SW-0260dd3364ca3393f320afb63260a557', 'KS-67fa1d2b66215c220b9651e7ca5de7ee', 'KMR-A004', 'Aktif', '2026-12-05', '2026-12-31'),
('SW-142549', 'KS-142549', 'KMR-A001', 'Selesai', '2026-12-01', '2026-12-08'),
('SW-206872', 'KS-206872', 'KMR-C015', 'Aktif', '2026-12-02', '0000-00-00'),
('SW-210265', 'KS-210265', 'KMR-B001', 'Aktif', '2026-12-02', '0000-00-00'),
('SW-2527d24f6f185430b8d9f25363641c1e', 'KS-9d815965bfc12ab6599614da653d4b5d', 'KMR-A003', 'Selesai', '2026-12-05', '2026-12-08');

-- --------------------------------------------------------

--
-- Table structure for table `invoice`
--

CREATE TABLE `invoice` (
  `id_invoice` varchar(50) NOT NULL,
  `id_pembayaran` varchar(50) NOT NULL,
  `nomor_invoice` varchar(50) NOT NULL,
  `file_pdf` varchar(255) DEFAULT NULL,
  `status_penerbitan` enum('Menunggu','Berhasil','Gagal') NOT NULL DEFAULT 'Menunggu',
  `diterbitkan_pada` datetime NOT NULL DEFAULT current_timestamp(),
  `kode_invoice` varchar(32) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `invoice`
--

INSERT INTO `invoice` (`id_invoice`, `id_pembayaran`, `nomor_invoice`, `file_pdf`, `status_penerbitan`, `diterbitkan_pada`, `kode_invoice`) VALUES
('INV001', 'TAG006', 'KOS-202612-001', NULL, 'Menunggu', '2026-12-09 17:33:02', 'INC006'),
('INV002', 'TAG007', 'KOS-202612-002', 'invoices/ea27111c9ac8ac09ee2cfd2ae6c7039d.pdf', 'Berhasil', '2026-12-09 17:34:21', 'INC007'),
('INV003', 'TAG011', 'KOS-202612-003', 'invoices/0b2006018e60c9ca52a47f9750e18c0e.pdf', 'Berhasil', '2026-12-09 19:29:01', 'INC008'),
('INV004', 'TAG010', 'KOS-202612-004', 'invoices/293cb4639ea94010a514fa2b82342a91.pdf', 'Berhasil', '2026-12-09 19:29:06', 'INC009'),
('INV005', 'TAG012', 'KOS-202612-005', 'invoices/6dea490eff5201f58a9df8a328546914.pdf', 'Berhasil', '2026-12-10 19:21:50', 'INC010'),
('INVPDF-17a3369f459662fb7b49f4e27babf3b7', 'INV-7dc12cf5f3aefd7d8c743b76a2ab0491', 'KOS-20261208-070724B80E', 'invoices/INVPDF-17a3369f459662fb7b49f4e27babf3b7.pdf', 'Berhasil', '2026-12-08 16:18:30', 'INC004'),
('INVPDF-383320f420b08e5500ace6667c56fddd', 'INV-f6477d1a3aa7a069095521c76d7688f4', 'KOS-20261207-2FF6AA3502', NULL, 'Gagal', '2026-12-07 23:24:03', 'INC001'),
('INVPDF-563e4accb483020f6be8ce14f7a21b43', 'INV-a41a5678882485f76c007fe54aec513d', 'KOS-20261207-1B7208ABE8', 'invoices/INVPDF-563e4accb483020f6be8ce14f7a21b43.pdf', 'Berhasil', '2026-12-07 23:46:43', 'INC002'),
('INVPDF-c9043809498d919c50fdefbf218c589c', 'INV-27f3cbf33d7f791e702c07df9cf86a53', 'KOS-20261208-D9AB7D6C0B', 'invoices/86d4ef4b238d9b0b652b0c5af4762a99.pdf', 'Berhasil', '2026-12-09 00:56:49', 'INC005'),
('INVPDF-eb55587c335d9e2051824642c4c60f6a', 'INV-cedac33457c47d8039420c60505b2a2a', 'KOS-20261207-8881BD8702', 'invoices/INVPDF-eb55587c335d9e2051824642c4c60f6a.pdf', 'Berhasil', '2026-12-07 23:49:50', 'INC003');

-- --------------------------------------------------------

--
-- Table structure for table `invoice_pdf_version`
--

CREATE TABLE `invoice_pdf_version` (
  `id_versi_pdf` bigint(20) UNSIGNED NOT NULL,
  `id_invoice` varchar(50) NOT NULL,
  `file_pdf` varchar(255) NOT NULL,
  `sha256` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `versi_template_pdf` varchar(32) NOT NULL,
  `sumber_versi` enum('penerbitan_awal','regenerasi','backfill') NOT NULL,
  `dibuat_pada` datetime DEFAULT NULL,
  `dicatat_pada` datetime NOT NULL DEFAULT current_timestamp(),
  `id_admin` varchar(50) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `invoice_pdf_version`
--

INSERT INTO `invoice_pdf_version` (`id_versi_pdf`, `id_invoice`, `file_pdf`, `sha256`, `versi_template_pdf`, `sumber_versi`, `dibuat_pada`, `dicatat_pada`, `id_admin`) VALUES
(1, 'INVPDF-17a3369f459662fb7b49f4e27babf3b7', 'invoices/INVPDF-17a3369f459662fb7b49f4e27babf3b7.pdf', '9be4a8cfe04fe20304d957d108f649eb4284c970826c1b9145ef6efa57480048', 'legacy-unverified', 'backfill', NULL, '2026-12-09 00:01:47', NULL),
(2, 'INVPDF-563e4accb483020f6be8ce14f7a21b43', 'invoices/INVPDF-563e4accb483020f6be8ce14f7a21b43.pdf', '4c933ffa7d8986171c857c33cf3fd14202e9740b430d839e1fd5f834f924ce0a', 'legacy-unverified', 'backfill', NULL, '2026-12-09 00:01:47', NULL),
(3, 'INVPDF-eb55587c335d9e2051824642c4c60f6a', 'invoices/INVPDF-eb55587c335d9e2051824642c4c60f6a.pdf', '52fe3768570da6b813aceb9e2041b5773db51e2b40ce7dfd6f0439e183b04958', 'legacy-unverified', 'backfill', NULL, '2026-12-09 00:01:47', NULL),
(4, 'INVPDF-c9043809498d919c50fdefbf218c589c', 'invoices/5d1a56a1f74ffb5d6c6dad3bffe47172.pdf', 'bf65710381e3949a0318a3d1e767c2c5e50ac6038b3a1c1ef299fb7852567d50', 'v1', 'penerbitan_awal', '2026-12-09 00:56:50', '2026-12-09 00:56:50', 'ADM-001'),
(5, 'INVPDF-c9043809498d919c50fdefbf218c589c', 'invoices/86d4ef4b238d9b0b652b0c5af4762a99.pdf', '0eb67928ab82f00a7865afd90381b6b4c842e8ae7a266646a5e89b19dafdfa27', 'v1', 'regenerasi', '2026-12-09 17:00:20', '2026-12-09 17:00:20', 'ADM-001'),
(6, 'INV002', 'invoices/ea27111c9ac8ac09ee2cfd2ae6c7039d.pdf', '791d946bdcd10f88c2ed8e065533b8ced867cca303039e970674c66d7d0f4b2a', 'v1', 'penerbitan_awal', '2026-12-09 17:34:21', '2026-12-09 17:34:21', 'ADM-001'),
(7, 'INV003', 'invoices/0b2006018e60c9ca52a47f9750e18c0e.pdf', 'fc6b1c713dbc8bae68f03dd81e0f79b30965895b51e5b78ba3bce8b910786e76', 'v1', 'penerbitan_awal', '2026-12-09 19:29:02', '2026-12-09 19:29:02', 'ADM-001'),
(8, 'INV004', 'invoices/eb9abe03c9fadaab2a3090df285f3ea1.pdf', 'e066b7e39981f5bde93c3d97db38a154c180e1911a1eaba662df0ac14dbe6598', 'v1', 'penerbitan_awal', '2026-12-09 19:29:07', '2026-12-09 19:29:07', 'ADM-001'),
(9, 'INV004', 'invoices/293cb4639ea94010a514fa2b82342a91.pdf', 'fca90b067990a044b0d17e4502951cda1207d665e00c21b2f4a5c0f2847cb210', 'v2-cicilan', 'regenerasi', '2026-12-09 19:37:42', '2026-12-09 19:37:42', NULL),
(10, 'INV005', 'invoices/6dea490eff5201f58a9df8a328546914.pdf', '39c36e3873ca19d59e2f49c69cb6a43fee545cdf8650ec8482a713fd885c4f74', 'v1', 'penerbitan_awal', '2026-12-10 19:21:56', '2026-12-10 19:21:56', 'ADM-001');

--
-- Triggers `invoice_pdf_version`
--
DELIMITER $$
CREATE TRIGGER `trg_invoice_pdf_version_no_delete` BEFORE DELETE ON `invoice_pdf_version` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Riwayat versi PDF tidak dapat dihapus.'
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_invoice_pdf_version_no_update` BEFORE UPDATE ON `invoice_pdf_version` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Riwayat versi PDF hanya dapat ditambah.'
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `invoice_snapshot`
--

CREATE TABLE `invoice_snapshot` (
  `id_invoice` varchar(50) NOT NULL,
  `nomor_invoice` varchar(50) NOT NULL,
  `id_pembayaran` varchar(50) NOT NULL,
  `nama_penghuni` varchar(50) DEFAULT NULL,
  `nomor_kamar` varchar(50) DEFAULT NULL,
  `periode_pembayaran` varchar(50) DEFAULT NULL,
  `nominal` int(11) DEFAULT NULL,
  `metode_pembayaran` enum('QRIS','Offline') DEFAULT NULL,
  `tanggal_bayar` datetime DEFAULT NULL,
  `tanggal_konfirmasi` datetime DEFAULT NULL,
  `nama_admin_pengonfirmasi` varchar(100) DEFAULT NULL,
  `waktu_penerbitan_pertama` datetime DEFAULT NULL,
  `versi_template_pdf` varchar(32) NOT NULL,
  `status_verifikasi` enum('Lengkap','Tidak lengkap') NOT NULL,
  `sumber_data_snapshot` varchar(32) NOT NULL,
  `sumber_data_per_field` longtext NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `invoice_snapshot`
--

INSERT INTO `invoice_snapshot` (`id_invoice`, `nomor_invoice`, `id_pembayaran`, `nama_penghuni`, `nomor_kamar`, `periode_pembayaran`, `nominal`, `metode_pembayaran`, `tanggal_bayar`, `tanggal_konfirmasi`, `nama_admin_pengonfirmasi`, `waktu_penerbitan_pertama`, `versi_template_pdf`, `status_verifikasi`, `sumber_data_snapshot`, `sumber_data_per_field`) VALUES
('INV001', 'KOS-202612-001', 'TAG006', 'andre siarait', 'B-001', 'Desember 2026', 110000000, 'QRIS', NULL, '2026-12-09 17:33:02', 'admin1', '2026-12-09 11:33:02', 'v1', 'Tidak lengkap', 'penerbitan_awal', '{\"nomor_invoice\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"id_pembayaran\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"nama_penghuni\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"nomor_kamar\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"periode_pembayaran\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"nominal\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"metode_pembayaran\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"tanggal_bayar\":{\"source\":\"database_at_initial_issuance\",\"verified\":false},\"tanggal_konfirmasi\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"nama_admin_pengonfirmasi\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"waktu_penerbitan_pertama\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"versi_template_pdf\":{\"source\":\"database_at_initial_issuance\",\"verified\":true}}'),
('INV002', 'KOS-202612-002', 'TAG007', 'ilham', 'A-004', 'Desember 2026', 1234, 'QRIS', '2026-12-09 17:34:10', '2026-12-09 17:34:21', 'admin1', '2026-12-09 11:34:21', 'v1', 'Lengkap', 'penerbitan_awal', '{\"nomor_invoice\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"id_pembayaran\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"nama_penghuni\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"nomor_kamar\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"periode_pembayaran\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"nominal\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"metode_pembayaran\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"tanggal_bayar\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"tanggal_konfirmasi\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"nama_admin_pengonfirmasi\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"waktu_penerbitan_pertama\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"versi_template_pdf\":{\"source\":\"database_at_initial_issuance\",\"verified\":true}}'),
('INV003', 'KOS-202612-003', 'TAG011', 'ilham', 'A-004', 'Desember 2026', 50000, 'QRIS', '2026-12-09 19:28:35', '2026-12-09 19:29:01', 'admin1', '2026-12-09 13:29:01', 'v1', 'Lengkap', 'penerbitan_awal', '{\"nomor_invoice\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"id_pembayaran\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"nama_penghuni\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"nomor_kamar\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"periode_pembayaran\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"nominal\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"metode_pembayaran\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"tanggal_bayar\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"tanggal_konfirmasi\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"nama_admin_pengonfirmasi\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"waktu_penerbitan_pertama\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"versi_template_pdf\":{\"source\":\"database_at_initial_issuance\",\"verified\":true}}'),
('INV004', 'KOS-202612-004', 'TAG010', 'ilham', 'A-004', 'Desember 2026', 50000, 'Offline', '2026-12-09 19:28:40', '2026-12-09 19:29:06', 'admin1', '2026-12-09 13:29:06', 'v1', 'Lengkap', 'penerbitan_awal', '{\"nomor_invoice\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"id_pembayaran\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"nama_penghuni\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"nomor_kamar\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"periode_pembayaran\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"nominal\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"metode_pembayaran\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"tanggal_bayar\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"tanggal_konfirmasi\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"nama_admin_pengonfirmasi\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"waktu_penerbitan_pertama\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"versi_template_pdf\":{\"source\":\"database_at_initial_issuance\",\"verified\":true}}'),
('INV005', 'KOS-202612-005', 'TAG012', 'ilham', 'A-004', 'Desember 2026', 1000000, 'QRIS', '2026-12-10 18:39:10', '2026-12-10 19:21:50', 'admin1', '2026-12-10 13:21:50', 'v1', 'Lengkap', 'penerbitan_awal', '{\"nomor_invoice\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"id_pembayaran\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"nama_penghuni\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"nomor_kamar\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"periode_pembayaran\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"nominal\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"metode_pembayaran\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"tanggal_bayar\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"tanggal_konfirmasi\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"nama_admin_pengonfirmasi\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"waktu_penerbitan_pertama\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"versi_template_pdf\":{\"source\":\"database_at_initial_issuance\",\"verified\":true}}'),
('INVPDF-17a3369f459662fb7b49f4e27babf3b7', 'KOS-20261208-070724B80E', 'INV-7dc12cf5f3aefd7d8c743b76a2ab0491', 'ilham', 'A-004', 'Desember 2026', 345555, 'Offline', '2026-12-08 16:18:11', '2026-12-08 16:18:24', 'admin1', NULL, 'legacy-unverified', 'Tidak lengkap', 'backfill_pdf', '{\"nama_penghuni\":{\"source\":\"legacy_pdf\",\"verified\":true,\"matches_current_database\":true},\"nomor_kamar\":{\"source\":\"legacy_pdf\",\"verified\":true,\"matches_current_database\":true},\"periode_pembayaran\":{\"source\":\"legacy_pdf\",\"verified\":true,\"matches_current_database\":true},\"nominal\":{\"source\":\"legacy_pdf\",\"verified\":true,\"matches_current_database\":true},\"metode_pembayaran\":{\"source\":\"legacy_pdf\",\"verified\":true,\"matches_current_database\":true},\"tanggal_konfirmasi\":{\"source\":\"legacy_pdf\",\"verified\":true,\"matches_current_database\":true},\"nomor_invoice\":{\"source\":\"legacy_pdf\",\"verified\":true,\"matches_current_database\":true},\"id_pembayaran\":{\"source\":\"legacy_pdf\",\"verified\":true,\"matches_current_database\":true},\"tanggal_bayar\":{\"source\":\"payment_record\",\"verified\":true,\"matches_current_database\":true},\"nama_admin_pengonfirmasi\":{\"source\":\"legacy_pdf\",\"verified\":true,\"matches_current_database\":true},\"waktu_penerbitan_pertama\":{\"source\":\"unknown_legacy_history\",\"verified\":false,\"matches_current_database\":null},\"versi_template_pdf\":{\"source\":\"unknown_legacy_template\",\"verified\":false,\"matches_current_database\":null}}'),
('INVPDF-563e4accb483020f6be8ce14f7a21b43', 'KOS-20261207-1B7208ABE8', 'INV-a41a5678882485f76c007fe54aec513d', 'ilham', 'A-004', 'Desember 2026', 21000, 'Offline', '2026-12-07 23:27:13', '2026-12-07 23:46:43', 'admin1', NULL, 'legacy-unverified', 'Tidak lengkap', 'backfill_pdf', '{\"nama_penghuni\":{\"source\":\"legacy_pdf\",\"verified\":true,\"matches_current_database\":true},\"nomor_kamar\":{\"source\":\"legacy_pdf\",\"verified\":true,\"matches_current_database\":true},\"periode_pembayaran\":{\"source\":\"legacy_pdf\",\"verified\":true,\"matches_current_database\":true},\"nominal\":{\"source\":\"legacy_pdf\",\"verified\":true,\"matches_current_database\":true},\"metode_pembayaran\":{\"source\":\"legacy_pdf\",\"verified\":true,\"matches_current_database\":true},\"tanggal_konfirmasi\":{\"source\":\"legacy_pdf\",\"verified\":true,\"matches_current_database\":true},\"nomor_invoice\":{\"source\":\"legacy_pdf\",\"verified\":true,\"matches_current_database\":true},\"id_pembayaran\":{\"source\":\"legacy_pdf\",\"verified\":true,\"matches_current_database\":true},\"tanggal_bayar\":{\"source\":\"payment_record\",\"verified\":true,\"matches_current_database\":true},\"nama_admin_pengonfirmasi\":{\"source\":\"legacy_pdf\",\"verified\":true,\"matches_current_database\":true},\"waktu_penerbitan_pertama\":{\"source\":\"unknown_legacy_history\",\"verified\":false,\"matches_current_database\":null},\"versi_template_pdf\":{\"source\":\"unknown_legacy_template\",\"verified\":false,\"matches_current_database\":null}}'),
('INVPDF-c9043809498d919c50fdefbf218c589c', 'KOS-20261208-D9AB7D6C0B', 'INV-27f3cbf33d7f791e702c07df9cf86a53', 'ilham', 'A-004', 'Desember 2026', 12000, 'QRIS', '2026-12-09 00:56:23', '2026-12-09 00:56:49', 'admin1', '2026-12-08 18:56:49', 'v1', 'Lengkap', 'penerbitan_awal', '{\"nomor_invoice\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"id_pembayaran\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"nama_penghuni\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"nomor_kamar\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"periode_pembayaran\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"nominal\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"metode_pembayaran\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"tanggal_bayar\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"tanggal_konfirmasi\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"nama_admin_pengonfirmasi\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"waktu_penerbitan_pertama\":{\"source\":\"database_at_initial_issuance\",\"verified\":true},\"versi_template_pdf\":{\"source\":\"database_at_initial_issuance\",\"verified\":true}}'),
('INVPDF-eb55587c335d9e2051824642c4c60f6a', 'KOS-20261207-8881BD8702', 'INV-cedac33457c47d8039420c60505b2a2a', 'ilham', 'A-004', 'Desember 2026', 430, 'QRIS', NULL, '2026-12-07 23:49:49', 'admin1', NULL, 'legacy-unverified', 'Tidak lengkap', 'backfill_pdf', '{\"nama_penghuni\":{\"source\":\"legacy_pdf\",\"verified\":true,\"matches_current_database\":true},\"nomor_kamar\":{\"source\":\"legacy_pdf\",\"verified\":true,\"matches_current_database\":true},\"periode_pembayaran\":{\"source\":\"legacy_pdf\",\"verified\":true,\"matches_current_database\":true},\"nominal\":{\"source\":\"legacy_pdf\",\"verified\":true,\"matches_current_database\":true},\"metode_pembayaran\":{\"source\":\"legacy_pdf\",\"verified\":true,\"matches_current_database\":true},\"tanggal_konfirmasi\":{\"source\":\"legacy_pdf\",\"verified\":true,\"matches_current_database\":true},\"nomor_invoice\":{\"source\":\"legacy_pdf\",\"verified\":true,\"matches_current_database\":true},\"id_pembayaran\":{\"source\":\"legacy_pdf\",\"verified\":true,\"matches_current_database\":true},\"tanggal_bayar\":{\"source\":\"payment_record\",\"verified\":false,\"matches_current_database\":true},\"nama_admin_pengonfirmasi\":{\"source\":\"legacy_pdf\",\"verified\":true,\"matches_current_database\":true},\"waktu_penerbitan_pertama\":{\"source\":\"unknown_legacy_history\",\"verified\":false,\"matches_current_database\":null},\"versi_template_pdf\":{\"source\":\"unknown_legacy_template\",\"verified\":false,\"matches_current_database\":null}}');

--
-- Triggers `invoice_snapshot`
--
DELIMITER $$
CREATE TRIGGER `trg_invoice_snapshot_no_delete` BEFORE DELETE ON `invoice_snapshot` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Snapshot invoice tidak dapat dihapus.'
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_invoice_snapshot_no_update` BEFORE UPDATE ON `invoice_snapshot` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Snapshot invoice tidak dapat diubah, gunakan koreksi append-only.'
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `invoice_snapshot_correction`
--

CREATE TABLE `invoice_snapshot_correction` (
  `id_koreksi` bigint(20) UNSIGNED NOT NULL,
  `id_invoice` varchar(50) NOT NULL,
  `nomor_revisi` int(10) UNSIGNED NOT NULL,
  `nilai_lama` longtext NOT NULL,
  `nilai_baru` longtext NOT NULL,
  `alasan` text NOT NULL,
  `sumber_bukti` varchar(1000) NOT NULL,
  `id_admin` varchar(50) NOT NULL,
  `dicatat_pada` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Triggers `invoice_snapshot_correction`
--
DELIMITER $$
CREATE TRIGGER `trg_invoice_snapshot_correction_no_delete` BEFORE DELETE ON `invoice_snapshot_correction` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Riwayat koreksi snapshot tidak dapat dihapus.'
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_invoice_snapshot_correction_no_update` BEFORE UPDATE ON `invoice_snapshot_correction` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Riwayat koreksi snapshot hanya dapat ditambah.'
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `jenis_kos`
--

CREATE TABLE `jenis_kos` (
  `id_jenis_kos` varchar(50) NOT NULL,
  `jenis_kos` varchar(50) NOT NULL,
  `harga` int(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `jenis_kos`
--

INSERT INTO `jenis_kos` (`id_jenis_kos`, `jenis_kos`, `harga`) VALUES
('JK-A', 'Grade A · Premium', 1200000),
('JK-B', 'Grade B · Standar', 1000000),
('JK-C', 'Grade C · Ekonomis', 800000);

-- --------------------------------------------------------

--
-- Table structure for table `kamar`
--

CREATE TABLE `kamar` (
  `id_kamar` varchar(50) NOT NULL,
  `id_jenis_kos` varchar(50) NOT NULL,
  `no_kamar` varchar(50) NOT NULL,
  `lantai` varchar(50) NOT NULL,
  `status` varchar(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `kamar`
--

INSERT INTO `kamar` (`id_kamar`, `id_jenis_kos`, `no_kamar`, `lantai`, `status`) VALUES
('KMR-A001', 'JK-A', 'A-001', '1', 'Kosong'),
('KMR-A002', 'JK-A', 'A-002', '1', 'Diperbaiki'),
('KMR-A003', 'JK-A', 'A-003', '1', 'Kosong'),
('KMR-A004', 'JK-A', 'A-004', '1', 'Terisi'),
('KMR-A005', 'JK-A', 'A-005', '1', 'Kosong'),
('KMR-A006', 'JK-A', 'A-006', '1', 'Kosong'),
('KMR-A007', 'JK-A', 'A-007', '1', 'Kosong'),
('KMR-A008', 'JK-A', 'A-008', '1', 'Kosong'),
('KMR-A009', 'JK-A', 'A-009', '1', 'Kosong'),
('KMR-A010', 'JK-A', 'A-010', '1', 'Kosong'),
('KMR-A011', 'JK-A', 'A-011', '2', 'Kosong'),
('KMR-A012', 'JK-A', 'A-012', '2', 'Kosong'),
('KMR-A013', 'JK-A', 'A-013', '2', 'Kosong'),
('KMR-A014', 'JK-A', 'A-014', '2', 'Kosong'),
('KMR-A015', 'JK-A', 'A-015', '2', 'Kosong'),
('KMR-A016', 'JK-A', 'A-016', '2', 'Kosong'),
('KMR-A017', 'JK-A', 'A-017', '2', 'Kosong'),
('KMR-A018', 'JK-A', 'A-018', '2', 'Kosong'),
('KMR-A019', 'JK-A', 'A-019', '2', 'Kosong'),
('KMR-A020', 'JK-A', 'A-020', '2', 'Kosong'),
('KMR-B001', 'JK-B', 'B-001', '2', 'Terisi'),
('KMR-B002', 'JK-B', 'B-002', '2', 'Kosong'),
('KMR-B003', 'JK-B', 'B-003', '2', 'Kosong'),
('KMR-B004', 'JK-B', 'B-004', '2', 'Kosong'),
('KMR-B005', 'JK-B', 'B-005', '2', 'Kosong'),
('KMR-B006', 'JK-B', 'B-006', '2', 'Kosong'),
('KMR-B007', 'JK-B', 'B-007', '2', 'Kosong'),
('KMR-B008', 'JK-B', 'B-008', '2', 'Kosong'),
('KMR-B009', 'JK-B', 'B-009', '2', 'Kosong'),
('KMR-B010', 'JK-B', 'B-010', '2', 'Kosong'),
('KMR-B011', 'JK-B', 'B-011', '3', 'Kosong'),
('KMR-B012', 'JK-B', 'B-012', '3', 'Kosong'),
('KMR-B013', 'JK-B', 'B-013', '3', 'Kosong'),
('KMR-B014', 'JK-B', 'B-014', '3', 'Kosong'),
('KMR-B015', 'JK-B', 'B-015', '3', 'Kosong'),
('KMR-C001', 'JK-C', 'C-001', '3', 'Kosong'),
('KMR-C002', 'JK-C', 'C-002', '3', 'Kosong'),
('KMR-C003', 'JK-C', 'C-003', '3', 'Kosong'),
('KMR-C004', 'JK-C', 'C-004', '3', 'Kosong'),
('KMR-C005', 'JK-C', 'C-005', '3', 'Kosong'),
('KMR-C006', 'JK-C', 'C-006', '3', 'Kosong'),
('KMR-C007', 'JK-C', 'C-007', '3', 'Kosong'),
('KMR-C008', 'JK-C', 'C-008', '3', 'Kosong'),
('KMR-C009', 'JK-C', 'C-009', '3', 'Kosong'),
('KMR-C010', 'JK-C', 'C-010', '3', 'Kosong'),
('KMR-C011', 'JK-C', 'C-011', '3', 'Kosong'),
('KMR-C012', 'JK-C', 'C-012', '3', 'Kosong'),
('KMR-C013', 'JK-C', 'C-013', '3', 'Kosong'),
('KMR-C014', 'JK-C', 'C-014', '3', 'Kosong'),
('KMR-C015', 'JK-C', 'C-015', '3', 'Terisi');

-- --------------------------------------------------------

--
-- Table structure for table `keluhan`
--

CREATE TABLE `keluhan` (
  `id_keluhan` varchar(50) NOT NULL,
  `id_customer` varchar(50) NOT NULL,
  `lokasi` varchar(100) NOT NULL,
  `deskripsi` text NOT NULL,
  `tanggal_lapor` datetime DEFAULT current_timestamp(),
  `status` enum('Belum ditangani','Diproses','Selesai') DEFAULT 'Belum ditangani'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `keluhan`
--

INSERT INTO `keluhan` (`id_keluhan`, `id_customer`, `lokasi`, `deskripsi`, `tanggal_lapor`, `status`) VALUES
('KLH-1796444003', 'KS-67fa1d2b66215c220b9651e7ca5de7ee', 'Kamar', 'plafon saya bocorr', '2026-12-05 11:13:23', 'Selesai'),
('PRB001', 'KS-67fa1d2b66215c220b9651e7ca5de7ee', 'Kamar mandi', 'mampet', '2026-12-09 20:21:55', 'Selesai');

-- --------------------------------------------------------

--
-- Table structure for table `kosans_id_sequence`
--

CREATE TABLE `kosans_id_sequence` (
  `sequence_name` varchar(32) NOT NULL,
  `last_value` bigint(20) UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `kosans_id_sequence`
--

INSERT INTO `kosans_id_sequence` (`sequence_name`, `last_value`) VALUES
('cicilan_letter_no_202612', 2),
('cicilan_pengajuan', 1),
('invoice', 10),
('invoice_no_202612', 5),
('invoice_pk', 5),
('keluhan', 1),
('tagihan', 12);

-- --------------------------------------------------------

--
-- Table structure for table `password_reset_requests`
--

CREATE TABLE `password_reset_requests` (
  `id_reset_request` bigint(20) UNSIGNED NOT NULL,
  `id_customer` varchar(50) NOT NULL,
  `requested_at` datetime NOT NULL DEFAULT current_timestamp(),
  `status` enum('pending','approved','rejected','expired') NOT NULL DEFAULT 'pending',
  `processed_by_admin` varchar(50) DEFAULT NULL,
  `decided_at` datetime DEFAULT NULL,
  `temporary_password_hash` varchar(255) DEFAULT NULL,
  `expires_at` datetime DEFAULT NULL,
  `used_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `password_reset_requests`
--

INSERT INTO `password_reset_requests` (`id_reset_request`, `id_customer`, `requested_at`, `status`, `processed_by_admin`, `decided_at`, `temporary_password_hash`, `expires_at`, `used_at`) VALUES
(1, 'KS-67fa1d2b66215c220b9651e7ca5de7ee', '2026-12-11 11:03:15', 'approved', 'ADM-001', '2026-12-11 11:04:32', NULL, '2026-12-12 11:04:32', '2026-12-11 11:04:54');

-- --------------------------------------------------------

--
-- Table structure for table `pembayaran`
--

CREATE TABLE `pembayaran` (
  `id_pembayaran` varchar(50) NOT NULL,
  `id_sewa` varchar(50) NOT NULL,
  `periode` varchar(50) NOT NULL,
  `nominal` int(11) NOT NULL,
  `jatuh_tempo` date NOT NULL,
  `status` enum('Menunggu','Menunggu verifikasi admin','Lunas','Ditolak') DEFAULT 'Menunggu',
  `metode_pembayaran` enum('QRIS','Offline') DEFAULT NULL,
  `catatan` text DEFAULT NULL,
  `tanggal_bayar` datetime DEFAULT NULL,
  `tanggal_konfirmasi` datetime DEFAULT NULL,
  `id_admin_konfirmasi` varchar(50) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `kode_tagihan` varchar(32) NOT NULL,
  `id_pembayaran_induk` varchar(50) DEFAULT NULL,
  `nomor_cicilan` smallint(5) UNSIGNED DEFAULT NULL,
  `percobaan_cicilan` smallint(5) UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `pembayaran`
--

INSERT INTO `pembayaran` (`id_pembayaran`, `id_sewa`, `periode`, `nominal`, `jatuh_tempo`, `status`, `metode_pembayaran`, `catatan`, `tanggal_bayar`, `tanggal_konfirmasi`, `id_admin_konfirmasi`, `created_at`, `kode_tagihan`, `id_pembayaran_induk`, `nomor_cicilan`, `percobaan_cicilan`) VALUES
('INV-27f3cbf33d7f791e702c07df9cf86a53', 'SW-0260dd3364ca3393f320afb63260a557', 'Desember 2026', 12000, '2026-12-16', 'Lunas', 'QRIS', 'uang wifi mas', '2026-12-09 00:56:23', '2026-12-09 00:56:49', 'ADM-001', '2026-12-08 17:56:02', 'TAG005', NULL, NULL, NULL),
('INV-7dc12cf5f3aefd7d8c743b76a2ab0491', 'SW-0260dd3364ca3393f320afb63260a557', 'Desember 2026', 345555, '2026-12-15', 'Lunas', 'Offline', '', '2026-12-08 16:18:11', '2026-12-08 16:18:24', 'ADM-001', '2026-12-08 08:18:32', 'TAG004', NULL, NULL, NULL),
('INV-a41a5678882485f76c007fe54aec513d', 'SW-0260dd3364ca3393f320afb63260a557', 'Desember 2026', 21000, '2026-12-08', 'Lunas', 'Offline', '', '2026-12-07 23:27:13', '2026-12-07 23:46:43', 'ADM-001', '2026-12-07 16:25:21', 'TAG002', NULL, NULL, NULL),
('INV-cedac33457c47d8039420c60505b2a2a', 'SW-0260dd3364ca3393f320afb63260a557', 'Desember 2026', 430, '2026-12-14', 'Lunas', 'QRIS', '', NULL, '2026-12-07 23:49:49', 'ADM-001', '2026-12-07 16:37:27', 'TAG003', NULL, NULL, NULL),
('INV-f6477d1a3aa7a069095521c76d7688f4', 'SW-0260dd3364ca3393f320afb63260a557', 'Desember 2026', 12000000, '2026-12-14', 'Lunas', 'QRIS', '', '2026-12-07 16:25:48', NULL, NULL, '2026-12-07 13:26:36', 'TAG001', NULL, NULL, NULL),
('TAG006', 'SW-210265', 'Desember 2026', 110000000, '2026-12-16', 'Lunas', 'QRIS', '', NULL, '2026-12-09 17:33:02', 'ADM-001', '2026-12-09 09:59:09', 'TAG006', NULL, NULL, NULL),
('TAG007', 'SW-0260dd3364ca3393f320afb63260a557', 'Desember 2026', 1234, '2026-12-16', 'Lunas', 'QRIS', '', '2026-12-09 17:34:10', '2026-12-09 17:34:21', 'ADM-001', '2026-12-09 10:33:58', 'TAG007', NULL, NULL, NULL),
('TAG008', 'SW-0260dd3364ca3393f320afb63260a557', 'Desember 2026', 23456, '2026-12-16', 'Ditolak', 'Offline', 'Alasan penolakan admin: pembayaran kurang', '2026-12-09 17:53:47', NULL, NULL, '2026-12-09 10:53:17', 'TAG008', NULL, NULL, NULL),
('TAG009', 'SW-0260dd3364ca3393f320afb63260a557', 'Desember 2026', 100000, '2026-12-16', 'Lunas', NULL, '', NULL, '2026-12-09 19:29:06', 'ADM-001', '2026-12-09 11:37:52', 'TAG009', NULL, NULL, NULL),
('TAG010', 'SW-0260dd3364ca3393f320afb63260a557', 'Desember 2026', 50000, '2026-12-20', 'Lunas', 'Offline', 'Pembayaran cicilan 1 dari pengajuan CIC001', '2026-12-09 19:28:40', '2026-12-09 19:29:06', 'ADM-001', '2026-12-09 12:22:45', 'TAG010', 'TAG009', 1, 1),
('TAG011', 'SW-0260dd3364ca3393f320afb63260a557', 'Desember 2026', 50000, '2026-12-31', 'Lunas', 'QRIS', 'Pembayaran cicilan 2 dari pengajuan CIC001', '2026-12-09 19:28:35', '2026-12-09 19:29:01', 'ADM-001', '2026-12-09 12:22:45', 'TAG011', 'TAG009', 2, 1),
('TAG012', 'SW-0260dd3364ca3393f320afb63260a557', 'Desember 2026', 1000000, '2026-12-31', 'Lunas', 'QRIS', 'bayar', '2026-12-10 18:39:10', '2026-12-10 19:21:50', 'ADM-001', '2026-12-10 11:38:34', 'TAG012', NULL, NULL, NULL);

--
-- Triggers `pembayaran`
--
DELIMITER $$
CREATE TRIGGER `trg_pembayaran_cicilan_fields_insert` BEFORE INSERT ON `pembayaran` FOR EACH ROW BEGIN
    IF (
        NEW.id_pembayaran_induk IS NULL
        AND (NEW.nomor_cicilan IS NOT NULL OR NEW.percobaan_cicilan IS NOT NULL)
    ) OR (
        NEW.id_pembayaran_induk IS NOT NULL
        AND (
            NEW.id_pembayaran_induk = NEW.id_pembayaran
            OR NEW.nomor_cicilan IS NULL
            OR NEW.nomor_cicilan = 0
            OR NEW.percobaan_cicilan IS NULL
            OR NEW.percobaan_cicilan = 0
        )
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Relasi dan nomor percobaan pembayaran cicilan tidak valid.';
    END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_pembayaran_cicilan_fields_update` BEFORE UPDATE ON `pembayaran` FOR EACH ROW BEGIN
    IF (
        NEW.id_pembayaran_induk IS NULL
        AND (NEW.nomor_cicilan IS NOT NULL OR NEW.percobaan_cicilan IS NOT NULL)
    ) OR (
        NEW.id_pembayaran_induk IS NOT NULL
        AND (
            NEW.id_pembayaran_induk = NEW.id_pembayaran
            OR NEW.nomor_cicilan IS NULL
            OR NEW.nomor_cicilan = 0
            OR NEW.percobaan_cicilan IS NULL
            OR NEW.percobaan_cicilan = 0
        )
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Relasi dan nomor percobaan pembayaran cicilan tidak valid.';
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `pengeluaran`
--

CREATE TABLE `pengeluaran` (
  `id_pengeluaran` bigint(20) UNSIGNED NOT NULL,
  `tanggal_transaksi` date NOT NULL,
  `id_kategori` smallint(5) UNSIGNED NOT NULL,
  `judul` varchar(150) NOT NULL,
  `deskripsi` text DEFAULT NULL,
  `nominal` decimal(15,0) UNSIGNED NOT NULL,
  `metode_pembayaran` enum('Tunai','Transfer bank','QRIS','Lainnya') NOT NULL,
  `id_kamar` varchar(50) DEFAULT NULL,
  `catatan` varchar(1000) DEFAULT NULL,
  `id_admin_pencatat` varchar(50) NOT NULL,
  `diperbarui_oleh` varchar(50) DEFAULT NULL,
  `status` enum('Aktif','Dibatalkan') NOT NULL DEFAULT 'Aktif',
  `alasan_pembatalan` varchar(1000) DEFAULT NULL,
  `dibatalkan_oleh` varchar(50) DEFAULT NULL,
  `dibatalkan_pada` datetime DEFAULT NULL,
  `dibuat_pada` timestamp NOT NULL DEFAULT current_timestamp(),
  `diperbarui_pada` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ;

--
-- Dumping data for table `pengeluaran`
--

INSERT INTO `pengeluaran` (`id_pengeluaran`, `tanggal_transaksi`, `id_kategori`, `judul`, `deskripsi`, `nominal`, `metode_pembayaran`, `id_kamar`, `catatan`, `id_admin_pencatat`, `diperbarui_oleh`, `status`, `alasan_pembatalan`, `dibatalkan_oleh`, `dibatalkan_pada`, `dibuat_pada`, `diperbarui_pada`) VALUES
(1, '2026-12-09', 6, 'dfgh', NULL, 2345, 'Transfer bank', NULL, NULL, 'ADM-001', NULL, 'Aktif', NULL, NULL, NULL, '2026-12-09 13:43:25', '2026-12-09 13:43:25');

-- --------------------------------------------------------

--
-- Table structure for table `pengeluaran_audit`
--

CREATE TABLE `pengeluaran_audit` (
  `id_audit` bigint(20) UNSIGNED NOT NULL,
  `id_pengeluaran` bigint(20) UNSIGNED NOT NULL,
  `aksi` enum('Dibuat','Diubah','Dibatalkan') NOT NULL,
  `data_sebelum` longtext NOT NULL,
  `data_sesudah` longtext NOT NULL,
  `id_admin` varchar(50) NOT NULL,
  `dicatat_pada` timestamp NOT NULL DEFAULT current_timestamp()
) ;

--
-- Dumping data for table `pengeluaran_audit`
--

INSERT INTO `pengeluaran_audit` (`id_audit`, `id_pengeluaran`, `aksi`, `data_sebelum`, `data_sesudah`, `id_admin`, `dicatat_pada`) VALUES
(1, 1, 'Dibuat', '[]', '{\"tanggal_transaksi\":\"2026-12-09\",\"id_kategori\":6,\"kategori\":\"Kebersihan\",\"judul\":\"dfgh\",\"deskripsi\":null,\"nominal\":\"2345\",\"metode_pembayaran\":\"Transfer bank\",\"id_kamar\":null,\"nomor_kamar\":null,\"catatan\":null,\"status\":\"Aktif\",\"alasan_pembatalan\":null,\"id_admin_pencatat\":\"ADM-001\",\"diperbarui_oleh\":null,\"dibatalkan_oleh\":null,\"dibatalkan_pada\":null,\"bukti_aktif\":null}', 'ADM-001', '2026-12-09 13:43:25');

-- --------------------------------------------------------

--
-- Table structure for table `pengeluaran_bukti`
--

CREATE TABLE `pengeluaran_bukti` (
  `id_bukti` bigint(20) UNSIGNED NOT NULL,
  `id_pengeluaran` bigint(20) UNSIGNED NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `nama_asli` varchar(255) NOT NULL,
  `mime_type` enum('image/jpeg','image/png','application/pdf') NOT NULL,
  `bukti_aktif` tinyint(1) DEFAULT 1,
  `diunggah_oleh` varchar(50) NOT NULL,
  `diunggah_pada` timestamp NOT NULL DEFAULT current_timestamp()
) ;

-- --------------------------------------------------------

--
-- Table structure for table `pengeluaran_kategori`
--

CREATE TABLE `pengeluaran_kategori` (
  `id_kategori` smallint(5) UNSIGNED NOT NULL,
  `nama` varchar(100) NOT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `dibuat_pada` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `pengeluaran_kategori`
--

INSERT INTO `pengeluaran_kategori` (`id_kategori`, `nama`, `aktif`, `dibuat_pada`) VALUES
(1, 'Renovasi', 1, '2026-12-09 13:41:09'),
(2, 'Perawatan dan perbaikan', 1, '2026-12-09 13:41:09'),
(3, 'Utilitas', 1, '2026-12-09 13:41:09'),
(4, 'Perlengkapan dan inventaris', 1, '2026-12-09 13:41:09'),
(5, 'Operasional', 1, '2026-12-09 13:41:09'),
(6, 'Kebersihan', 1, '2026-12-09 13:41:09'),
(7, 'Keamanan', 1, '2026-12-09 13:41:09'),
(8, 'Lainnya', 1, '2026-12-09 13:41:09');

-- --------------------------------------------------------

--
-- Table structure for table `pengumuman`
--

CREATE TABLE `pengumuman` (
  `id_pengumuman` varchar(50) NOT NULL,
  `judul` varchar(150) NOT NULL,
  `tanggal` date NOT NULL,
  `isi` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `pesan_kontak`
--

CREATE TABLE `pesan_kontak` (
  `id_pesan` varchar(50) NOT NULL,
  `tanggal` datetime DEFAULT current_timestamp(),
  `nama` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `no_kontak` varchar(20) DEFAULT NULL,
  `subjek` varchar(150) NOT NULL,
  `pesan` text NOT NULL,
  `status` enum('Baru','Dibaca') DEFAULT 'Baru'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `pesan_kontak`
--

INSERT INTO `pesan_kontak` (`id_pesan`, `tanggal`, `nama`, `email`, `no_kontak`, `subjek`, `pesan`, `status`) VALUES
('MSG-179621364936', '2026-12-02 19:14:09', 'ktohtjj', 'sdhhjhj@hjhjd', '083142527416', 'Pertanyaan kamar', 'info kamar', 'Dibaca'),
('MSG-179621368355', '2026-12-02 19:14:43', 'Andra Kurniawan', 'andraknw@gmail.com', '083142527416', 'Pertanyaan kamar', 'info kamar?', 'Dibaca');

-- --------------------------------------------------------

--
-- Table structure for table `reservasi`
--

CREATE TABLE `reservasi` (
  `id_reservasi` varchar(50) NOT NULL,
  `id_customer` varchar(50) NOT NULL,
  `jenis_pengajuan` varchar(100) NOT NULL,
  `tanggal_mulai` date NOT NULL,
  `durasi_keterangan` varchar(100) NOT NULL,
  `catatan` text DEFAULT NULL,
  `status` enum('Menunggu','Disetujui','Ditolak') DEFAULT 'Menunggu',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `reservasi`
--

INSERT INTO `reservasi` (`id_reservasi`, `id_customer`, `jenis_pengajuan`, `tanggal_mulai`, `durasi_keterangan`, `catatan`, `status`, `created_at`) VALUES
('RSV-1796214388', 'KS-210265', 'Perpanjangan sewa', '2026-12-02', '1 bulan', 'ddjnjdjdjdnjdnjdjndjdjndjndjndj', 'Disetujui', '2026-12-02 12:26:28');

-- --------------------------------------------------------

--
-- Table structure for table `security_audit_log`
--

CREATE TABLE `security_audit_log` (
  `id_security_audit` bigint(20) UNSIGNED NOT NULL,
  `id_customer` varchar(50) NOT NULL,
  `id_reset_request` bigint(20) UNSIGNED DEFAULT NULL,
  `event_type` enum('request_submitted','request_approved','request_rejected','request_expired','temporary_password_issued','temporary_password_used','password_changed') NOT NULL,
  `actor_type` enum('public','tenant','admin','system') NOT NULL,
  `actor_id` varchar(50) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `security_audit_log`
--

INSERT INTO `security_audit_log` (`id_security_audit`, `id_customer`, `id_reset_request`, `event_type`, `actor_type`, `actor_id`, `created_at`) VALUES
(1, 'KS-67fa1d2b66215c220b9651e7ca5de7ee', 1, 'request_submitted', 'public', NULL, '2026-12-11 11:03:15'),
(2, 'KS-67fa1d2b66215c220b9651e7ca5de7ee', 1, 'request_approved', 'admin', 'ADM-001', '2026-12-11 11:04:32'),
(3, 'KS-67fa1d2b66215c220b9651e7ca5de7ee', 1, 'temporary_password_issued', 'admin', 'ADM-001', '2026-12-11 11:04:32'),
(4, 'KS-67fa1d2b66215c220b9651e7ca5de7ee', 1, 'temporary_password_used', 'tenant', 'KS-67fa1d2b66215c220b9651e7ca5de7ee', '2026-12-11 11:04:54'),
(5, 'KS-67fa1d2b66215c220b9651e7ca5de7ee', 1, 'password_changed', 'tenant', 'KS-67fa1d2b66215c220b9651e7ca5de7ee', '2026-12-11 11:05:11');

-- --------------------------------------------------------

--
-- Table structure for table `surat_tagihan_cicilan`
--

CREATE TABLE `surat_tagihan_cicilan` (
  `id_surat` bigint(20) UNSIGNED NOT NULL,
  `id_jadwal` bigint(20) UNSIGNED NOT NULL,
  `nomor_surat` varchar(40) NOT NULL,
  `nama_penghuni` varchar(100) NOT NULL,
  `nomor_kamar` varchar(50) NOT NULL,
  `periode` varchar(50) NOT NULL,
  `nominal` int(10) UNSIGNED NOT NULL,
  `jatuh_tempo` date NOT NULL,
  `status_penerbitan` enum('Menunggu','Berhasil','Gagal') NOT NULL DEFAULT 'Menunggu',
  `file_pdf` varchar(255) DEFAULT NULL,
  `sha256` char(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `diterbitkan_pada` datetime DEFAULT NULL,
  `dibuat_pada` datetime NOT NULL DEFAULT current_timestamp()
) ;

--
-- Dumping data for table `surat_tagihan_cicilan`
--

INSERT INTO `surat_tagihan_cicilan` (`id_surat`, `id_jadwal`, `nomor_surat`, `nama_penghuni`, `nomor_kamar`, `periode`, `nominal`, `jatuh_tempo`, `status_penerbitan`, `file_pdf`, `sha256`, `diterbitkan_pada`, `dibuat_pada`) VALUES
(1, 1, 'SKC-202612-001', 'ilham', 'A-004', 'Desember 2026', 50000, '2026-12-20', 'Berhasil', 'installment-letters/77cfb979271a9d88f90c348be995e5c0.pdf', 'ace78575d8ad4c74b9c64ba7b537bf3e555a095d88a83296c3ed3afd6eec3eb2', '2026-12-09 19:22:46', '2026-12-09 19:22:45'),
(2, 2, 'SKC-202612-002', 'ilham', 'A-004', 'Desember 2026', 50000, '2026-12-31', 'Berhasil', 'installment-letters/794e59d238e65c89fe383cbc4b0d9faa.pdf', '7b95605bd160a493f17925c73262dac5d511ecc4a0a1885af9272556ec1ef2ff', '2026-12-09 19:22:46', '2026-12-09 19:22:45');

--
-- Triggers `surat_tagihan_cicilan`
--
DELIMITER $$
CREATE TRIGGER `trg_surat_tagihan_cicilan_no_delete` BEFORE DELETE ON `surat_tagihan_cicilan` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Surat Tagihan Cicilan tidak dapat dihapus.'
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_surat_tagihan_cicilan_snapshot_immutable` BEFORE UPDATE ON `surat_tagihan_cicilan` FOR EACH ROW BEGIN
    IF NOT (OLD.id_jadwal <=> NEW.id_jadwal)
        OR NOT (OLD.nomor_surat <=> NEW.nomor_surat)
        OR NOT (OLD.nama_penghuni <=> NEW.nama_penghuni)
        OR NOT (OLD.nomor_kamar <=> NEW.nomor_kamar)
        OR NOT (OLD.periode <=> NEW.periode)
        OR NOT (OLD.nominal <=> NEW.nominal)
        OR NOT (OLD.jatuh_tempo <=> NEW.jatuh_tempo)
        OR NOT (OLD.dibuat_pada <=> NEW.dibuat_pada) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Snapshot Surat Tagihan Cicilan tidak dapat diubah.';
    END IF;
END
$$
DELIMITER ;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admin`
--
ALTER TABLE `admin`
  ADD PRIMARY KEY (`id_admin`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indexes for table `cicilan_idempotensi`
--
ALTER TABLE `cicilan_idempotensi`
  ADD PRIMARY KEY (`idempotency_key`),
  ADD KEY `idx_cicilan_idempotensi_resource` (`resource_id`);

--
-- Indexes for table `cicilan_jadwal`
--
ALTER TABLE `cicilan_jadwal`
  ADD PRIMARY KEY (`id_jadwal`),
  ADD UNIQUE KEY `uq_cicilan_jadwal_parent_no` (`id_pembayaran_induk`,`nomor_cicilan`),
  ADD UNIQUE KEY `uq_cicilan_jadwal_usulan_no` (`id_pengajuan`,`id_usulan`,`nomor_cicilan`),
  ADD KEY `fk_cicilan_jadwal_usulan_detail` (`id_usulan`,`nomor_cicilan`);

--
-- Indexes for table `cicilan_pengajuan`
--
ALTER TABLE `cicilan_pengajuan`
  ADD PRIMARY KEY (`id_pengajuan`),
  ADD UNIQUE KEY `uq_cicilan_pengajuan_aktif` (`pembayaran_aktif`),
  ADD KEY `idx_cicilan_pengajuan_customer_status` (`id_customer`,`status`),
  ADD KEY `fk_cicilan_pengajuan_pembayaran_induk` (`id_pembayaran_induk`),
  ADD KEY `fk_cicilan_pengajuan_revisi_aktif` (`id_pengajuan`,`revisi_aktif`);

--
-- Indexes for table `cicilan_persetujuan`
--
ALTER TABLE `cicilan_persetujuan`
  ADD PRIMARY KEY (`id_persetujuan`),
  ADD UNIQUE KEY `uq_cicilan_persetujuan_pihak` (`id_usulan`,`pihak`),
  ADD KEY `idx_cicilan_persetujuan_customer` (`id_customer`),
  ADD KEY `idx_cicilan_persetujuan_admin` (`id_admin`);

--
-- Indexes for table `cicilan_usulan`
--
ALTER TABLE `cicilan_usulan`
  ADD PRIMARY KEY (`id_usulan`),
  ADD UNIQUE KEY `uq_cicilan_usulan_revisi` (`id_pengajuan`,`nomor_revisi`),
  ADD UNIQUE KEY `uq_cicilan_usulan_pengajuan_id` (`id_pengajuan`,`id_usulan`);

--
-- Indexes for table `cicilan_usulan_detail`
--
ALTER TABLE `cicilan_usulan_detail`
  ADD PRIMARY KEY (`id_usulan`,`nomor_cicilan`);

--
-- Indexes for table `customer`
--
ALTER TABLE `customer`
  ADD PRIMARY KEY (`id_customer`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indexes for table `detail_sewa`
--
ALTER TABLE `detail_sewa`
  ADD PRIMARY KEY (`id_sewa`),
  ADD UNIQUE KEY `id_customer` (`id_customer`,`id_kamar`),
  ADD KEY `id_kamar` (`id_kamar`);

--
-- Indexes for table `invoice`
--
ALTER TABLE `invoice`
  ADD PRIMARY KEY (`id_invoice`),
  ADD UNIQUE KEY `uq_invoice_pembayaran` (`id_pembayaran`),
  ADD UNIQUE KEY `uq_invoice_nomor` (`nomor_invoice`),
  ADD UNIQUE KEY `uq_invoice_kode_invoice` (`kode_invoice`);

--
-- Indexes for table `invoice_pdf_version`
--
ALTER TABLE `invoice_pdf_version`
  ADD PRIMARY KEY (`id_versi_pdf`),
  ADD UNIQUE KEY `uq_invoice_pdf_version_path` (`file_pdf`),
  ADD KEY `idx_invoice_pdf_version_invoice` (`id_invoice`),
  ADD KEY `idx_invoice_pdf_version_admin` (`id_admin`);

--
-- Indexes for table `invoice_snapshot`
--
ALTER TABLE `invoice_snapshot`
  ADD PRIMARY KEY (`id_invoice`),
  ADD UNIQUE KEY `uq_invoice_snapshot_nomor_invoice` (`nomor_invoice`);

--
-- Indexes for table `invoice_snapshot_correction`
--
ALTER TABLE `invoice_snapshot_correction`
  ADD PRIMARY KEY (`id_koreksi`),
  ADD UNIQUE KEY `uq_invoice_snapshot_correction_revision` (`id_invoice`,`nomor_revisi`),
  ADD KEY `idx_invoice_snapshot_correction_admin` (`id_admin`);

--
-- Indexes for table `jenis_kos`
--
ALTER TABLE `jenis_kos`
  ADD PRIMARY KEY (`id_jenis_kos`);

--
-- Indexes for table `kamar`
--
ALTER TABLE `kamar`
  ADD PRIMARY KEY (`id_kamar`),
  ADD KEY `idx_jenis_kos` (`id_jenis_kos`);

--
-- Indexes for table `keluhan`
--
ALTER TABLE `keluhan`
  ADD PRIMARY KEY (`id_keluhan`),
  ADD KEY `fk_keluhan_customer` (`id_customer`);

--
-- Indexes for table `kosans_id_sequence`
--
ALTER TABLE `kosans_id_sequence`
  ADD PRIMARY KEY (`sequence_name`);

--
-- Indexes for table `password_reset_requests`
--
ALTER TABLE `password_reset_requests`
  ADD PRIMARY KEY (`id_reset_request`),
  ADD KEY `idx_password_reset_customer_status` (`id_customer`,`status`,`requested_at`),
  ADD KEY `idx_password_reset_expiry` (`status`,`expires_at`),
  ADD KEY `fk_password_reset_admin` (`processed_by_admin`);

--
-- Indexes for table `pembayaran`
--
ALTER TABLE `pembayaran`
  ADD PRIMARY KEY (`id_pembayaran`),
  ADD UNIQUE KEY `uq_pembayaran_kode_tagihan` (`kode_tagihan`),
  ADD UNIQUE KEY `uq_pembayaran_cicilan_percobaan` (`id_pembayaran_induk`,`nomor_cicilan`,`percobaan_cicilan`),
  ADD KEY `fk_pembayaran_sewa` (`id_sewa`),
  ADD KEY `idx_pembayaran_admin_konfirmasi` (`id_admin_konfirmasi`),
  ADD KEY `idx_pembayaran_cicilan_induk` (`id_pembayaran_induk`,`nomor_cicilan`);

--
-- Indexes for table `pengeluaran`
--
ALTER TABLE `pengeluaran`
  ADD PRIMARY KEY (`id_pengeluaran`),
  ADD KEY `idx_pengeluaran_tanggal_status` (`tanggal_transaksi`,`status`),
  ADD KEY `idx_pengeluaran_kategori_tanggal` (`id_kategori`,`tanggal_transaksi`),
  ADD KEY `idx_pengeluaran_status` (`status`),
  ADD KEY `idx_pengeluaran_kamar` (`id_kamar`),
  ADD KEY `fk_pengeluaran_admin_pencatat` (`id_admin_pencatat`),
  ADD KEY `fk_pengeluaran_admin_editor` (`diperbarui_oleh`),
  ADD KEY `fk_pengeluaran_admin_pembatal` (`dibatalkan_oleh`);

--
-- Indexes for table `pengeluaran_audit`
--
ALTER TABLE `pengeluaran_audit`
  ADD PRIMARY KEY (`id_audit`),
  ADD KEY `idx_pengeluaran_audit_pengeluaran` (`id_pengeluaran`,`dicatat_pada`),
  ADD KEY `idx_pengeluaran_audit_admin` (`id_admin`);

--
-- Indexes for table `pengeluaran_bukti`
--
ALTER TABLE `pengeluaran_bukti`
  ADD PRIMARY KEY (`id_bukti`),
  ADD UNIQUE KEY `uq_pengeluaran_bukti_path` (`file_path`),
  ADD UNIQUE KEY `uq_pengeluaran_bukti_satu_aktif` (`id_pengeluaran`,`bukti_aktif`),
  ADD KEY `idx_pengeluaran_bukti_pengeluaran` (`id_pengeluaran`,`diunggah_pada`),
  ADD KEY `fk_pengeluaran_bukti_admin` (`diunggah_oleh`);

--
-- Indexes for table `pengeluaran_kategori`
--
ALTER TABLE `pengeluaran_kategori`
  ADD PRIMARY KEY (`id_kategori`),
  ADD UNIQUE KEY `uq_pengeluaran_kategori_nama` (`nama`),
  ADD KEY `idx_pengeluaran_kategori_aktif` (`aktif`);

--
-- Indexes for table `pengumuman`
--
ALTER TABLE `pengumuman`
  ADD PRIMARY KEY (`id_pengumuman`);

--
-- Indexes for table `pesan_kontak`
--
ALTER TABLE `pesan_kontak`
  ADD PRIMARY KEY (`id_pesan`);

--
-- Indexes for table `reservasi`
--
ALTER TABLE `reservasi`
  ADD PRIMARY KEY (`id_reservasi`),
  ADD KEY `fk_reservasi_customer` (`id_customer`);

--
-- Indexes for table `security_audit_log`
--
ALTER TABLE `security_audit_log`
  ADD PRIMARY KEY (`id_security_audit`),
  ADD KEY `idx_security_audit_customer_time` (`id_customer`,`created_at`),
  ADD KEY `idx_security_audit_request` (`id_reset_request`);

--
-- Indexes for table `surat_tagihan_cicilan`
--
ALTER TABLE `surat_tagihan_cicilan`
  ADD PRIMARY KEY (`id_surat`),
  ADD UNIQUE KEY `uq_surat_tagihan_cicilan_jadwal` (`id_jadwal`),
  ADD UNIQUE KEY `uq_surat_tagihan_cicilan_nomor` (`nomor_surat`),
  ADD UNIQUE KEY `uq_surat_tagihan_cicilan_file` (`file_pdf`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `cicilan_jadwal`
--
ALTER TABLE `cicilan_jadwal`
  MODIFY `id_jadwal` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `cicilan_persetujuan`
--
ALTER TABLE `cicilan_persetujuan`
  MODIFY `id_persetujuan` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `cicilan_usulan`
--
ALTER TABLE `cicilan_usulan`
  MODIFY `id_usulan` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `invoice_pdf_version`
--
ALTER TABLE `invoice_pdf_version`
  MODIFY `id_versi_pdf` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `invoice_snapshot_correction`
--
ALTER TABLE `invoice_snapshot_correction`
  MODIFY `id_koreksi` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `password_reset_requests`
--
ALTER TABLE `password_reset_requests`
  MODIFY `id_reset_request` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `pengeluaran`
--
ALTER TABLE `pengeluaran`
  MODIFY `id_pengeluaran` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `pengeluaran_audit`
--
ALTER TABLE `pengeluaran_audit`
  MODIFY `id_audit` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `pengeluaran_bukti`
--
ALTER TABLE `pengeluaran_bukti`
  MODIFY `id_bukti` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `pengeluaran_kategori`
--
ALTER TABLE `pengeluaran_kategori`
  MODIFY `id_kategori` smallint(5) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `security_audit_log`
--
ALTER TABLE `security_audit_log`
  MODIFY `id_security_audit` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `surat_tagihan_cicilan`
--
ALTER TABLE `surat_tagihan_cicilan`
  MODIFY `id_surat` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `cicilan_jadwal`
--
ALTER TABLE `cicilan_jadwal`
  ADD CONSTRAINT `fk_cicilan_jadwal_pembayaran_induk` FOREIGN KEY (`id_pembayaran_induk`) REFERENCES `pembayaran` (`id_pembayaran`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_cicilan_jadwal_pengajuan_usulan` FOREIGN KEY (`id_pengajuan`,`id_usulan`) REFERENCES `cicilan_usulan` (`id_pengajuan`, `id_usulan`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_cicilan_jadwal_usulan_detail` FOREIGN KEY (`id_usulan`,`nomor_cicilan`) REFERENCES `cicilan_usulan_detail` (`id_usulan`, `nomor_cicilan`) ON UPDATE CASCADE;

--
-- Constraints for table `cicilan_pengajuan`
--
ALTER TABLE `cicilan_pengajuan`
  ADD CONSTRAINT `fk_cicilan_pengajuan_customer` FOREIGN KEY (`id_customer`) REFERENCES `customer` (`id_customer`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_cicilan_pengajuan_pembayaran_induk` FOREIGN KEY (`id_pembayaran_induk`) REFERENCES `pembayaran` (`id_pembayaran`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_cicilan_pengajuan_revisi_aktif` FOREIGN KEY (`id_pengajuan`,`revisi_aktif`) REFERENCES `cicilan_usulan` (`id_pengajuan`, `nomor_revisi`) ON UPDATE CASCADE;

--
-- Constraints for table `cicilan_persetujuan`
--
ALTER TABLE `cicilan_persetujuan`
  ADD CONSTRAINT `fk_cicilan_persetujuan_admin` FOREIGN KEY (`id_admin`) REFERENCES `admin` (`id_admin`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_cicilan_persetujuan_customer` FOREIGN KEY (`id_customer`) REFERENCES `customer` (`id_customer`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_cicilan_persetujuan_usulan` FOREIGN KEY (`id_usulan`) REFERENCES `cicilan_usulan` (`id_usulan`) ON UPDATE CASCADE;

--
-- Constraints for table `cicilan_usulan`
--
ALTER TABLE `cicilan_usulan`
  ADD CONSTRAINT `fk_cicilan_usulan_pengajuan` FOREIGN KEY (`id_pengajuan`) REFERENCES `cicilan_pengajuan` (`id_pengajuan`) ON UPDATE CASCADE;

--
-- Constraints for table `cicilan_usulan_detail`
--
ALTER TABLE `cicilan_usulan_detail`
  ADD CONSTRAINT `fk_cicilan_usulan_detail_usulan` FOREIGN KEY (`id_usulan`) REFERENCES `cicilan_usulan` (`id_usulan`) ON UPDATE CASCADE;

--
-- Constraints for table `detail_sewa`
--
ALTER TABLE `detail_sewa`
  ADD CONSTRAINT `detail_sewa_ibfk_1` FOREIGN KEY (`id_kamar`) REFERENCES `kamar` (`id_kamar`),
  ADD CONSTRAINT `detail_sewa_ibfk_2` FOREIGN KEY (`id_customer`) REFERENCES `customer` (`id_customer`);

--
-- Constraints for table `invoice`
--
ALTER TABLE `invoice`
  ADD CONSTRAINT `fk_invoice_pembayaran` FOREIGN KEY (`id_pembayaran`) REFERENCES `pembayaran` (`id_pembayaran`) ON UPDATE CASCADE;

--
-- Constraints for table `invoice_pdf_version`
--
ALTER TABLE `invoice_pdf_version`
  ADD CONSTRAINT `fk_invoice_pdf_version_admin` FOREIGN KEY (`id_admin`) REFERENCES `admin` (`id_admin`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_invoice_pdf_version_invoice` FOREIGN KEY (`id_invoice`) REFERENCES `invoice` (`id_invoice`) ON UPDATE CASCADE;

--
-- Constraints for table `invoice_snapshot`
--
ALTER TABLE `invoice_snapshot`
  ADD CONSTRAINT `fk_invoice_snapshot_invoice` FOREIGN KEY (`id_invoice`) REFERENCES `invoice` (`id_invoice`) ON UPDATE CASCADE;

--
-- Constraints for table `invoice_snapshot_correction`
--
ALTER TABLE `invoice_snapshot_correction`
  ADD CONSTRAINT `fk_invoice_snapshot_correction_admin` FOREIGN KEY (`id_admin`) REFERENCES `admin` (`id_admin`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_invoice_snapshot_correction_snapshot` FOREIGN KEY (`id_invoice`) REFERENCES `invoice_snapshot` (`id_invoice`) ON UPDATE CASCADE;

--
-- Constraints for table `kamar`
--
ALTER TABLE `kamar`
  ADD CONSTRAINT `kamar_ibfk_1` FOREIGN KEY (`id_jenis_kos`) REFERENCES `jenis_kos` (`id_jenis_kos`);

--
-- Constraints for table `keluhan`
--
ALTER TABLE `keluhan`
  ADD CONSTRAINT `fk_keluhan_customer` FOREIGN KEY (`id_customer`) REFERENCES `customer` (`id_customer`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `password_reset_requests`
--
ALTER TABLE `password_reset_requests`
  ADD CONSTRAINT `fk_password_reset_admin` FOREIGN KEY (`processed_by_admin`) REFERENCES `admin` (`id_admin`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_password_reset_customer` FOREIGN KEY (`id_customer`) REFERENCES `customer` (`id_customer`) ON UPDATE CASCADE;

--
-- Constraints for table `pembayaran`
--
ALTER TABLE `pembayaran`
  ADD CONSTRAINT `fk_pembayaran_admin_konfirmasi` FOREIGN KEY (`id_admin_konfirmasi`) REFERENCES `admin` (`id_admin`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pembayaran_cicilan_induk` FOREIGN KEY (`id_pembayaran_induk`) REFERENCES `pembayaran` (`id_pembayaran`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pembayaran_cicilan_jadwal` FOREIGN KEY (`id_pembayaran_induk`,`nomor_cicilan`) REFERENCES `cicilan_jadwal` (`id_pembayaran_induk`, `nomor_cicilan`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pembayaran_sewa` FOREIGN KEY (`id_sewa`) REFERENCES `detail_sewa` (`id_sewa`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `pengeluaran`
--
ALTER TABLE `pengeluaran`
  ADD CONSTRAINT `fk_pengeluaran_admin_editor` FOREIGN KEY (`diperbarui_oleh`) REFERENCES `admin` (`id_admin`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pengeluaran_admin_pembatal` FOREIGN KEY (`dibatalkan_oleh`) REFERENCES `admin` (`id_admin`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pengeluaran_admin_pencatat` FOREIGN KEY (`id_admin_pencatat`) REFERENCES `admin` (`id_admin`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pengeluaran_kamar` FOREIGN KEY (`id_kamar`) REFERENCES `kamar` (`id_kamar`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pengeluaran_kategori` FOREIGN KEY (`id_kategori`) REFERENCES `pengeluaran_kategori` (`id_kategori`) ON UPDATE CASCADE;

--
-- Constraints for table `pengeluaran_audit`
--
ALTER TABLE `pengeluaran_audit`
  ADD CONSTRAINT `fk_pengeluaran_audit_admin` FOREIGN KEY (`id_admin`) REFERENCES `admin` (`id_admin`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pengeluaran_audit_pengeluaran` FOREIGN KEY (`id_pengeluaran`) REFERENCES `pengeluaran` (`id_pengeluaran`) ON UPDATE CASCADE;

--
-- Constraints for table `pengeluaran_bukti`
--
ALTER TABLE `pengeluaran_bukti`
  ADD CONSTRAINT `fk_pengeluaran_bukti_admin` FOREIGN KEY (`diunggah_oleh`) REFERENCES `admin` (`id_admin`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pengeluaran_bukti_pengeluaran` FOREIGN KEY (`id_pengeluaran`) REFERENCES `pengeluaran` (`id_pengeluaran`) ON UPDATE CASCADE;

--
-- Constraints for table `reservasi`
--
ALTER TABLE `reservasi`
  ADD CONSTRAINT `fk_reservasi_customer` FOREIGN KEY (`id_customer`) REFERENCES `customer` (`id_customer`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `security_audit_log`
--
ALTER TABLE `security_audit_log`
  ADD CONSTRAINT `fk_security_audit_customer` FOREIGN KEY (`id_customer`) REFERENCES `customer` (`id_customer`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_security_audit_request` FOREIGN KEY (`id_reset_request`) REFERENCES `password_reset_requests` (`id_reset_request`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `surat_tagihan_cicilan`
--
ALTER TABLE `surat_tagihan_cicilan`
  ADD CONSTRAINT `fk_surat_tagihan_cicilan_jadwal` FOREIGN KEY (`id_jadwal`) REFERENCES `cicilan_jadwal` (`id_jadwal`) ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
