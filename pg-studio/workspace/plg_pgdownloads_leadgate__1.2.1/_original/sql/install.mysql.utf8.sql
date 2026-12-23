CREATE TABLE IF NOT EXISTS `#__pgdownloads_leads` (
    `id` int unsigned NOT NULL AUTO_INCREMENT,
    `name` varchar(255) NOT NULL DEFAULT '',
    `email` varchar(255) NOT NULL DEFAULT '',
    `item_id` int unsigned NOT NULL DEFAULT 0,
    `downloads_count` int unsigned NOT NULL DEFAULT 1,
    `ip_address` varchar(45) NOT NULL DEFAULT '',
    `created` datetime NOT NULL,
    `last_download` datetime NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `idx_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
