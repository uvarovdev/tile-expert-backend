-- Synthetic data only; the source dump contains no rows.
INSERT INTO orders (hash,token,number,name,description,pay_type,locale,create_date) VALUES
(MD5('demo-1'),SHA2('demo-user-1',256),'DEMO-001','Bathroom renovation','Ceramic tiles',1,'it-IT','2025-12-31 10:00:00'),
(MD5('demo-2'),SHA2('demo-user-2',256),'DEMO-002','Kitchen renovation','Porcelain tiles',1,'it-IT','2026-01-01 10:00:00'),
(MD5('demo-3'),SHA2('demo-user-3',256),'DEMO-003','Bathroom floor','Ceramic tiles',1,'it-IT','2026-01-01 12:00:00'),
(MD5('demo-4'),SHA2('demo-user-4',256),'DEMO-004','Hall renovation','Stone tiles',1,'it-IT','2026-02-02 10:00:00'),
(MD5('demo-5'),SHA2('demo-user-5',256),'DEMO-005','Arteseta tiles','Mosaic decoration',1,'it-IT','2025-01-01 00:00:00'),
(MD5('demo-6'),SHA2('demo-user-6',256),'DEMO-006','Terrace renovation','Porcelain tiles',1,'it-IT','2024-02-29 23:59:59');
INSERT INTO search_outbox (order_id) SELECT id FROM orders;
