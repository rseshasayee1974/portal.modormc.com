-- Author: ragul-onemodo
-- Created: 2026-12-01 14:23:13 Asia/Calcutta (UTC+05:30)
-- Hardened concrete testing permission definitions.

INSERT INTO mm_permissions (name, guard_name, module, description, is_system, created_at, updated_at)
SELECT p.name, 'web', p.module, p.description, 1, NOW(), NOW()
FROM (
    SELECT 'QC_EQUIPMENT.VIEW' AS name, 'QC_EQUIPMENT' AS module, 'View Lab Equipment' AS description
    UNION ALL SELECT 'QC_EQUIPMENT.CREATE', 'QC_EQUIPMENT', 'Create Lab Equipment'
    UNION ALL SELECT 'QC_EQUIPMENT.UPDATE', 'QC_EQUIPMENT', 'Update Lab Equipment'
    UNION ALL SELECT 'QC_EQUIPMENT.DELETE', 'QC_EQUIPMENT', 'Delete Lab Equipment'
    UNION ALL SELECT 'QC_CURING.VIEW', 'QC_CURING', 'View Curing & Custody'
    UNION ALL SELECT 'QC_CURING.CREATE', 'QC_CURING', 'Create Curing & Custody'
    UNION ALL SELECT 'QC_CURING.UPDATE', 'QC_CURING', 'Update Curing & Custody'
    UNION ALL SELECT 'QC_CONFORMITY.VIEW', 'QC_CONFORMITY', 'View IS 456 Conformity'
    UNION ALL SELECT 'QC_NCR.VIEW', 'QC_NCR', 'View Non-conformance Reports'
    UNION ALL SELECT 'QC_NCR.CREATE', 'QC_NCR', 'Create Non-conformance Reports'
    UNION ALL SELECT 'QC_NCR.UPDATE', 'QC_NCR', 'Update Non-conformance Reports'
    UNION ALL SELECT 'QC_NCR.CLOSE', 'QC_NCR', 'Close Non-conformance Reports'
) AS p
WHERE NOT EXISTS (
    SELECT 1 FROM mm_permissions existing
    WHERE existing.name = BINARY p.name AND existing.guard_name = 'web'
);
