-- ==============================================================================
-- Author: ragul-onemodo
-- Created: 2026-11-30 13:35:14 Asia/Calcutta (UTC+05:30)
-- ==============================================================================
-- HARDENED CONCRETE TESTING - SIDEBAR MENUS ONLY (mm_menus)
-- Adds the 7 Quality Control menu entries under the "quality" menu.
-- Idempotent: an entry that already exists (same alias or link, including a
-- soft-deleted one) is refreshed and restored instead of duplicated.
-- Touches only the mm_menus table. The pages also need their permissions
-- (QC_EQUIPMENT, QC_CURING, QC_CONFORMITY, QC_NCR) - see
-- 2026_11_30_hardened_concrete_testing.sql section 5.
-- Target: MySQL 5.7+ / 8.x / 9.x
-- ==============================================================================

-- Existing rows (same alias or link, including soft-deleted ones) are refreshed and restored.
UPDATE `mm_menus` x
JOIN (
    SELECT 'quality-testing-due' AS `alias`, 'Testing Due Board' AS `title`, 'quality/hardened/due' AS `link`, 'QC_TEST.VIEW' AS `permission_name`, 'CalendarIcon' AS `icon`, 3 AS `ordering`
    UNION ALL SELECT 'quality-lab-equipment', 'Lab Equipment', 'quality/configuration/lab-equipment', 'QC_EQUIPMENT.VIEW', 'WrenchScrewdriverIcon', 6
    UNION ALL SELECT 'quality-curing-board', 'Curing Board', 'quality/hardened/curing', 'QC_CURING.VIEW', 'CubeTransparentIcon', 7
    UNION ALL SELECT 'quality-curing-logs', 'Curing Logs', 'quality/hardened/curing-logs', 'QC_CURING.VIEW', 'PresentationChartLineIcon', 8
    UNION ALL SELECT 'quality-conformity', 'IS 456 Conformity', 'quality/hardened/conformity', 'QC_CONFORMITY.VIEW', 'ShieldCheckIcon', 9
    UNION ALL SELECT 'quality-ncr', 'Non-conformance (NCR)', 'quality/hardened/ncr', 'QC_NCR.VIEW', 'DocumentTextIcon', 10
    UNION ALL SELECT 'quality-hardened-reports', 'Hardened Concrete Reports', 'quality/reports/hardened', 'QC_REPORT.VIEW', 'DocumentChartBarIcon', 11
) AS m ON x.`alias` = BINARY m.`alias` OR x.`link` = BINARY m.`link`
CROSS JOIN (
    SELECT id FROM mm_menus
    WHERE menutype = 1 AND deleted_at IS NULL
      AND (LOWER(TRIM(alias)) IN ('quality', 'quality-control')
           OR TRIM(BOTH '/' FROM link) = 'quality/dashboard'
           OR LOWER(TRIM(title)) IN ('quality control', 'quality testing & report'))
    ORDER BY (LOWER(TRIM(alias)) = 'quality') DESC, id
    LIMIT 1
) AS qc_parent
SET x.`menutype` = 2, x.`title` = m.`title`, x.`alias` = m.`alias`, x.`link` = m.`link`, x.`icon` = m.`icon`,
    x.`published` = 1, x.`parent_id` = qc_parent.id, x.`level` = 1, x.`ordering` = m.`ordering`,
    x.`permission_name` = m.`permission_name`, x.`deleted_at` = NULL, x.`updated_at` = NOW();

INSERT INTO `mm_menus` (`menutype`, `title`, `alias`, `link`, `icon`, `published`, `parent_id`, `level`, `ordering`, `permission_name`, `created_at`, `updated_at`)
SELECT 2, m.`title`, m.`alias`, m.`link`, m.`icon`, 1, qc_parent.id, 1, m.`ordering`, m.`permission_name`, NOW(), NOW()
FROM (
    SELECT 'quality-testing-due' AS `alias`, 'Testing Due Board' AS `title`, 'quality/hardened/due' AS `link`, 'QC_TEST.VIEW' AS `permission_name`, 'CalendarIcon' AS `icon`, 3 AS `ordering`
    UNION ALL SELECT 'quality-lab-equipment', 'Lab Equipment', 'quality/configuration/lab-equipment', 'QC_EQUIPMENT.VIEW', 'WrenchScrewdriverIcon', 6
    UNION ALL SELECT 'quality-curing-board', 'Curing Board', 'quality/hardened/curing', 'QC_CURING.VIEW', 'CubeTransparentIcon', 7
    UNION ALL SELECT 'quality-curing-logs', 'Curing Logs', 'quality/hardened/curing-logs', 'QC_CURING.VIEW', 'PresentationChartLineIcon', 8
    UNION ALL SELECT 'quality-conformity', 'IS 456 Conformity', 'quality/hardened/conformity', 'QC_CONFORMITY.VIEW', 'ShieldCheckIcon', 9
    UNION ALL SELECT 'quality-ncr', 'Non-conformance (NCR)', 'quality/hardened/ncr', 'QC_NCR.VIEW', 'DocumentTextIcon', 10
    UNION ALL SELECT 'quality-hardened-reports', 'Hardened Concrete Reports', 'quality/reports/hardened', 'QC_REPORT.VIEW', 'DocumentChartBarIcon', 11
) AS m
CROSS JOIN (
    SELECT id FROM mm_menus
    WHERE menutype = 1 AND deleted_at IS NULL
      AND (LOWER(TRIM(alias)) IN ('quality', 'quality-control')
           OR TRIM(BOTH '/' FROM link) = 'quality/dashboard'
           OR LOWER(TRIM(title)) IN ('quality control', 'quality testing & report'))
    ORDER BY (LOWER(TRIM(alias)) = 'quality') DESC, id
    LIMIT 1
) AS qc_parent
WHERE NOT EXISTS (SELECT 1 FROM `mm_menus` x WHERE x.`alias` = BINARY m.`alias` OR x.`link` = BINARY m.`link`);
