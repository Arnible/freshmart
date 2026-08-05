<?php
/**
 * Demo/seed data for the Supermarket POS.
 * Seeded receipts, sales, the write-off and the return all flow through the
 * real costing engine, so every report (P&L, valuation, movements) reconciles.
 */

function bootstrap_defaults() {
    if ((int) scalar('SELECT COUNT(*) FROM roles') === 0) {
        q("INSERT INTO roles (name, description, permissions) VALUES ('admin', 'Full access to every module', '{\"all\":true}')");
        q("INSERT INTO roles (name, description, permissions) VALUES ('worker', 'Till and own sales history only', '{\"pos\":true,\"sales_own\":true}')");
    }
    if ((int) scalar('SELECT COUNT(*) FROM locations') === 0) {
        q("INSERT INTO locations (name, is_sales_point) VALUES ('Shop Floor', 1)");
        q("INSERT INTO locations (name, is_sales_point) VALUES ('Back Store', 0)");
    }
    $defaults = [
        'store_name'                => 'Supermarket POS',
        'currency'                  => 'UGX',
        'costing_method'            => 'weighted_average',
        'default_sales_location_id' => '1',
        'receipt_footer'            => 'Thank you for shopping with us!',
        'store_phone'               => '',
        'store_address'             => '',
    ];
    foreach ($defaults as $k => $v) q('INSERT IGNORE INTO settings (skey, svalue) VALUES (?, ?)', [$k, $v]);
}

/**
 * Empty start for going live: create roles/locations/settings and a single
 * admin account, with NO demo data. Returns false if any user already exists
 * (so it never clobbers a real account). Used by install.php?demo=0.
 */
function init_empty($adminUsername, $adminPassword, $adminFullName = 'Store Administrator') {
    bootstrap_defaults();
    if ((int) scalar('SELECT COUNT(*) FROM users') > 0) return false;
    $adminRole = (int) scalar("SELECT id FROM roles WHERE name = 'admin'");
    q('INSERT INTO users (username, password_hash, full_name, role_id) VALUES (?, ?, ?, ?)',
        [strtolower($adminUsername), password_hash($adminPassword, PASSWORD_BCRYPT), $adminFullName, $adminRole]);
    return true;
}

function seed_day($offset, $h = 10, $m = 0) {
    $d = new DateTime('now');
    $d->modify("$offset day");
    $d->setTime((int) $h, (int) $m, mt_rand(0, 59));
    return $d;
}
function seed_iso(DateTime $d) { return $d->format('Y-m-d H:i:s'); }
function seed_pick(array $a) { return $a[array_rand($a)]; }
/** Round a cash-tendered amount up to a sensible note/coin the customer would hand over. */
function seed_tender($total) {
    foreach ([1000, 2000, 5000, 10000, 20000, 50000] as $note) {
        if ($total <= $note) return $note;
    }
    return (float) (ceil($total / 10000) * 10000);
}

/** Returns true if it seeded, false if data already existed (and not forced). */
function seed_demo($force = false) {
    bootstrap_defaults();
    if ((int) scalar('SELECT COUNT(*) FROM users') > 0 && !$force) return false;

    if ($force) {
        $tables = ['audit_logs', 'pl_summaries', 'return_items', 'returns', 'payments', 'sale_items', 'sales',
            'stock_movements', 'stock_adjustments', 'stock_receipt_items', 'stock_receipts', 'cost_layers',
            'inventory_balances', 'expenses', 'products', 'categories', 'suppliers', 'users'];
        db()->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($tables as $t) db()->exec("DELETE FROM $t");
        foreach ($tables as $t) db()->exec("ALTER TABLE $t AUTO_INCREMENT = 1");
        db()->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    $hash = password_hash('super123', PASSWORD_BCRYPT);
    $adminRole = (int) scalar("SELECT id FROM roles WHERE name = 'admin'");
    $workerRole = (int) scalar("SELECT id FROM roles WHERE name = 'worker'");

    $pdo = db();
    $pdo->beginTransaction();
    try {
        // A demo store name so the branding is obviously editable in Settings.
        inv_set_setting('store_name', 'Freshmart Supermarket');
        inv_set_setting('store_phone', '+256 700 000 000');
        inv_set_setting('store_address', 'Plot 14, Nakasero Market Rd, Kampala');
        inv_set_setting('receipt_footer', 'Thank you for shopping at Freshmart!');

        q('INSERT INTO users (username, password_hash, full_name, phone, role_id) VALUES (?, ?, ?, ?, ?)', ['admin', $hash, 'Joseph Sakwa', '+256 700 111 222', $adminRole]);
        $adminId = last_id();
        q('INSERT INTO users (username, password_hash, full_name, phone, role_id) VALUES (?, ?, ?, ?, ?)', ['amina', $hash, 'Amina Nakato', '+256 701 333 444', $workerRole]);
        $aminaId = last_id();
        q('INSERT INTO users (username, password_hash, full_name, phone, role_id) VALUES (?, ?, ?, ?, ?)', ['brian', $hash, 'Brian Okello', '+256 702 555 666', $workerRole]);
        $brianId = last_id();
        $workers = [$aminaId, $brianId];

        // ---- Departments ----
        $cats = [];
        $catDefs = [
            ['Fresh Produce', 'Fruit and vegetables'],
            ['Bakery', 'Bread, buns and cakes'],
            ['Dairy & Eggs', 'Milk, yoghurt, cheese, eggs'],
            ['Beverages', 'Soft drinks, juice, water'],
            ['Groceries & Staples', 'Flour, rice, sugar, oil, tinned food'],
            ['Snacks & Confectionery', 'Crisps, biscuits, sweets'],
            ['Household & Cleaning', 'Detergents, tissue, cleaning'],
            ['Personal Care', 'Soap, toothpaste, lotion'],
        ];
        foreach ($catDefs as $i => [$name, $desc]) {
            q('INSERT INTO categories (name, description, sort_order) VALUES (?, ?, ?)', [$name, $desc, $i + 1]);
            $cats[$name] = last_id();
        }

        $insSup = 'INSERT INTO suppliers (name, contact_person, phone, email, address) VALUES (?, ?, ?, ?, ?)';
        q($insSup, ['Kampala Wholesale Traders', 'Sarah Nambi', '+256 772 500 600', 'orders@kwt.co.ug', 'Kikuubo, Kampala']); $sup1 = last_id();
        q($insSup, ['Rwenzori Beverage Distributors', 'Peter Wanyama', '+256 772 300 400', 'sales@rwenzoribev.co.ug', 'Ntinda Industrial Area']); $sup2 = last_id();
        q($insSup, ['Fresh Valley Dairy & Farms', 'Grace Auma', '+256 772 100 200', 'supply@freshvalley.co.ug', 'Mbarara']); $sup3 = last_id();
        q($insSup, ['Homecare Products Uganda', 'Daniel Ssempa', '+256 772 800 900', 'info@homecare.co.ug', 'Namanve Industrial Park']); $sup4 = last_id();

        // sku, barcode, name, brand, category, unit, pack size, buy, sell, supplier, reorder
        $productDefs = [
            ['SUP-BREAD-600',  '6001240000017', 'White Sandwich Bread',  'Hot Loaf',     'Bakery',                 'loaf',   '600 g',      3200,  4500, $sup1, 24],
            ['SUP-BUNS-6PK',   '6001240000024', 'Sweet Buns 6-pack',     'Hot Loaf',     'Bakery',                 'pack',   '6 pcs',      2800,  4000, $sup1, 18],
            ['SUP-MILK-1L',    '6001240000031', 'Fresh Milk',            'Fresh Valley', 'Dairy & Eggs',           'carton', '1 L',        3000,  4200, $sup3, 30],
            ['SUP-YOG-500',    '6001240000048', 'Strawberry Yoghurt',    'Fresh Valley', 'Dairy & Eggs',           'bottle', '500 ml',     3800,  5500, $sup3, 20],
            ['SUP-EGGS-30',    '6001240000055', 'Eggs Tray',             'Farm Fresh',   'Dairy & Eggs',           'tray',   '30 pcs',    12000, 15500, $sup3, 15],
            ['SUP-SODA-500',   '6001240000062', 'Cola Soft Drink',       'Coca-Cola',    'Beverages',              'bottle', '500 ml',     1300,  2000, $sup2, 60],
            ['SUP-WATER-1.5',  '6001240000079', 'Mineral Water',         'Rwenzori',     'Beverages',              'bottle', '1.5 L',      1500,  2500, $sup2, 60],
            ['SUP-JUICE-1L',   '6001240000086', 'Mango Juice',           'Splash',       'Beverages',              'carton', '1 L',        3500,  5000, $sup2, 25],
            ['SUP-RICE-2KG',   '6001240000093', 'Long Grain Rice',       'Supa',         'Groceries & Staples',    'pack',   '2 kg',       7800, 10000, $sup1, 30],
            ['SUP-SUGAR-1KG',  '6001240000109', 'White Sugar',           'Kakira',       'Groceries & Staples',    'pack',   '1 kg',       4200,  5500, $sup1, 40],
            ['SUP-FLOUR-2KG',  '6001240000116', 'Wheat Flour',           'Pembe',        'Groceries & Staples',    'pack',   '2 kg',       6500,  8500, $sup1, 25],
            ['SUP-OIL-2L',     '6001240000123', 'Cooking Oil',           'Fresh Fry',    'Groceries & Staples',    'bottle', '2 L',       14000, 18000, $sup1, 20],
            ['SUP-SALT-1KG',   '6001240000130', 'Table Salt',            'Kensalt',      'Groceries & Staples',    'pack',   '1 kg',       1200,  2000, $sup1, 30],
            ['SUP-BEANS-400',  '6001240000147', 'Baked Beans Tin',       'Heinz',        'Groceries & Staples',    'tin',    '400 g',      3400,  4800, $sup1, 24],
            ['SUP-TEA-100',    '6001240000154', 'Tea Leaves',            'Kericho Gold', 'Groceries & Staples',    'pack',   '100 g',      3600,  5000, $sup1, 20],
            ['SUP-CRISP-150',  '6001240000161', 'Potato Crisps',         'Simba',        'Snacks & Confectionery', 'pack',   '150 g',      2600,  4000, $sup1, 30],
            ['SUP-BISC-200',   '6001240000178', 'Digestive Biscuits',    'Britannia',    'Snacks & Confectionery', 'pack',   '200 g',      2900,  4200, $sup1, 30],
            ['SUP-CHOC-90',    '6001240000185', 'Milk Chocolate Bar',    'Cadbury',      'Snacks & Confectionery', 'bar',    '90 g',       3300,  5000, $sup1, 24],
            ['SUP-SOAP-800',   '6001240000192', 'Laundry Bar Soap',      'Mukwano',      'Household & Cleaning',   'bar',    '800 g',      4000,  5500, $sup4, 30],
            ['SUP-DET-1KG',    '6001240000208', 'Washing Powder',        'Omo',          'Household & Cleaning',   'pack',   '1 kg',       7500, 10000, $sup4, 20],
            ['SUP-TISS-10',    '6001240000215', 'Toilet Tissue 10-pack', 'Softcare',     'Household & Cleaning',   'pack',   '10 rolls',   9000, 12000, $sup4, 20],
            ['SUP-BLEACH-750', '6001240000222', 'Bleach',                'Jik',          'Household & Cleaning',   'bottle', '750 ml',     3800,  5200, $sup4, 20],
            ['SUP-TPASTE-140', '6001240000239', 'Toothpaste',            'Colgate',      'Personal Care',          'tube',   '140 g',      4500,  6500, $sup4, 25],
            ['SUP-BATHSOAP',   '6001240000246', 'Bath Soap',             'Geisha',       'Personal Care',          'bar',    '125 g',      1800,  2800, $sup4, 40],
            ['SUP-LOTION-400', '6001240000253', 'Body Lotion',           'Movit',        'Personal Care',          'bottle', '400 ml',     6800,  9500, $sup4, 20],
            ['SUP-BANANA-KG',  null,            'Matooke Bunch',         null,           'Fresh Produce',          'bunch',  'medium',     9000, 13000, $sup3, 10],
            ['SUP-TOM-TRAY',   null,            'Tomatoes Tray',         null,           'Fresh Produce',          'tray',   '~2 kg',      6000,  9000, $sup3, 12],
            ['SUP-ONION-NET',  null,            'Onions Net',            null,           'Fresh Produce',          'net',    '~1 kg',      4500,  7000, $sup3, 12],
        ];
        $products = [];
        foreach ($productDefs as $d) {
            [$sku, $barcode, $name, $brand, $cat, $unit, $size, $buy, $sell, $sup, $reorder] = $d;
            q('INSERT INTO products (sku, barcode, qr_payload, name, brand, category_id, unit, pack_size, buying_price, selling_price, supplier_id, reorder_level)
               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$sku, $barcode, $sku, $name, $brand, $cats[$cat], $unit, $size, $buy, $sell, $sup, $reorder]);
            $products[] = ['id' => last_id(), 'sku' => $sku, 'name' => $name, 'size' => $size,
                           'buy' => $buy, 'sell' => $sell, 'sup' => $sup];
        }
        $bySupplier = [];
        foreach ($products as $i => $p) $bySupplier[$p['sup']][] = $i;

        // ---- Stock receipts (opening stock ~35 days ago, top-ups since) ----
        $receiptDefs = [
            ['offset' => -35, 'supplier' => $sup1, 'invoice' => 'KWT-4471', 'transport' => 180000],
            ['offset' => -35, 'supplier' => $sup2, 'invoice' => 'RBD-1203', 'transport' => 120000],
            ['offset' => -34, 'supplier' => $sup3, 'invoice' => 'FVD-0088', 'transport' => 90000],
            ['offset' => -34, 'supplier' => $sup4, 'invoice' => 'HPU-2210', 'transport' => 110000],
            ['offset' => -16, 'supplier' => $sup1, 'invoice' => 'KWT-4519', 'transport' => 150000],
            ['offset' => -14, 'supplier' => $sup2, 'invoice' => 'RBD-1266', 'transport' => 100000],
            ['offset' => -12, 'supplier' => $sup3, 'invoice' => 'FVD-0131', 'transport' => 80000],
            ['offset' => -6,  'supplier' => $sup4, 'invoice' => 'HPU-2288', 'transport' => 95000],
        ];
        foreach ($receiptDefs as $r) {
            $when = seed_iso(seed_day($r['offset'], 8));
            $dateStr = substr($when, 0, 10);
            $lines = [];
            foreach ($bySupplier[$r['supplier']] as $pi) {
                $lines[] = [$pi, 40 + mt_rand(0, 5) * 20];
            }
            $goods = 0;
            foreach ($lines as [$pi, $qty]) $goods += $qty * $products[$pi]['buy'];
            $number = inv_next_doc_number('GRN', 'stock_receipts', 'receipt_number', $dateStr);
            q('INSERT INTO stock_receipts (receipt_number, supplier_id, location_id, invoice_ref, transport_cost, other_cost, goods_cost, total_cost, received_by, received_at)
               VALUES (?, ?, 1, ?, ?, 0, ?, ?, ?, ?)',
                [$number, $r['supplier'], $r['invoice'], $r['transport'], $goods, $goods + $r['transport'], $adminId, $when]);
            $receiptId = last_id();
            foreach ($lines as [$pi, $qty]) {
                $p = $products[$pi];
                $share = ($qty * $p['buy']) / $goods;
                $landed = $p['buy'] + ($r['transport'] * $share) / $qty;
                q('INSERT INTO stock_receipt_items (receipt_id, product_id, qty, unit_cost, landed_unit_cost, line_total)
                   VALUES (?, ?, ?, ?, ?, ?)', [$receiptId, $p['id'], $qty, $p['buy'], $landed, $qty * $p['buy']]);
                inv_add_stock(['productId' => $p['id'], 'locationId' => 1, 'qty' => $qty, 'unitCost' => $landed,
                    'movementType' => 'receipt', 'referenceType' => 'stock_receipt', 'referenceId' => $receiptId,
                    'userId' => $adminId, 'createdAt' => $when]);
            }
        }

        // ---- ~30 days of till sales through the real costing engine ----
        $customers = [null, null, null, null, null, 'Mama Sarah Restaurant', 'Kansanga Boarding School', 'Hotel Diplomat'];
        $methods = ['cash', 'cash', 'cash', 'cash', 'card', 'card', 'mobile_money', 'mobile_money', 'bank', 'credit'];
        $lastSaleId = null;

        for ($offset = -29; $offset <= 0; $offset++) {
            $salesToday = $offset === 0 ? 4 : 4 + mt_rand(0, 5);
            for ($n = 0; $n < $salesToday; $n++) {
                $when = seed_iso(seed_day($offset, 8 + mt_rand(0, 11), mt_rand(0, 59)));
                $dateStr = substr($when, 0, 10);
                $worker = seed_pick($workers);
                $payMethod = seed_pick($methods);
                $customer = seed_pick($customers);
                $number = inv_next_doc_number('SLS', 'sales', 'sale_number', $dateStr);
                $phone = $customer ? '+256 75' . (string) mt_rand(1000000, 1899999) : null;
                q('INSERT INTO sales (sale_number, worker_id, location_id, customer_name, customer_phone, subtotal, discount, total, total_cost, payment_method, created_at)
                   VALUES (?, ?, 1, ?, ?, 0, 0, 0, 0, ?, ?)', [$number, $worker, $customer, $phone, $payMethod, $when]);
                $saleId = last_id();

                $subtotal = 0; $totalCost = 0; $lines = 0;
                $chosen = [];
                $lineCount = 2 + mt_rand(0, 5);
                for ($li = 0; $li < $lineCount; $li++) {
                    $p = seed_pick($products);
                    if (in_array($p['id'], $chosen, true)) continue;
                    $chosen[] = $p['id'];
                    $qty = 1 + mt_rand(0, 3);
                    try {
                        $out = inv_remove_stock(['productId' => $p['id'], 'locationId' => 1, 'qty' => $qty, 'movementType' => 'sale',
                            'referenceType' => 'sale', 'referenceId' => $saleId, 'userId' => $worker, 'createdAt' => $when]);
                        q('INSERT INTO sale_items (sale_id, product_id, qty, unit_price, unit_cost, line_total, line_cost)
                           VALUES (?, ?, ?, ?, ?, ?, ?)', [$saleId, $p['id'], $qty, $p['sell'], $out['unitCost'], $qty * $p['sell'], $qty * $out['unitCost']]);
                        $subtotal += $qty * $p['sell'];
                        $totalCost += $qty * $out['unitCost'];
                        $lines++;
                    } catch (Throwable $e) { /* out of stock in demo generation — skip line */ }
                }
                if ($lines === 0) { q('DELETE FROM sales WHERE id = ?', [$saleId]); continue; }
                // Occasional till discount (loyalty / damaged packaging)
                $discount = mt_rand(1, 12) === 1 ? (float) (floor($subtotal * 0.05 / 500) * 500) : 0.0;
                $total = $subtotal - $discount;
                $tendered = $payMethod === 'cash' ? seed_tender($total) : null;
                q('UPDATE sales SET subtotal = ?, discount = ?, total = ?, total_cost = ?, amount_tendered = ?, change_due = ? WHERE id = ?',
                    [$subtotal, $discount, $total, $totalCost, $tendered, $tendered === null ? null : $tendered - $total, $saleId]);
                q('INSERT INTO payments (sale_id, method, amount, reference, received_by, created_at) VALUES (?, ?, ?, ?, ?, ?)',
                    [$saleId, $payMethod, $total, $payMethod === 'mobile_money' ? 'MM' . mt_rand(0, 99999999) : null, $worker, $when]);
                $lastSaleId = $saleId;
            }
        }

        // ---- One expiry write-off ----
        $expired = $products[2]; // fresh milk
        $when = seed_iso(seed_day(-6, 17));
        $adjNo = inv_next_doc_number('ADJ', 'stock_adjustments', 'adjustment_number', substr($when, 0, 10));
        $out = inv_remove_stock(['productId' => $expired['id'], 'locationId' => 1, 'qty' => 6, 'movementType' => 'write_off',
            'referenceType' => 'stock_adjustment', 'reason' => 'expiry: past best-before date', 'userId' => $adminId, 'createdAt' => $when]);
        q("INSERT INTO stock_adjustments (adjustment_number, product_id, location_id, qty_change, reason_type, reason, unit_cost, total_cost, adjusted_by, created_at)
           VALUES (?, ?, 1, -6, 'expiry', 'Cartons past best-before date pulled from the chiller', ?, ?, ?, ?)",
            [$adjNo, $expired['id'], $out['unitCost'], $out['totalCost'], $adminId, $when]);

        // ---- One return against the most recent sale ----
        if ($lastSaleId) {
            $si = one('SELECT * FROM sale_items WHERE sale_id = ? LIMIT 1', [$lastSaleId]);
            if ($si) {
                $rWhen = seed_iso(seed_day(0, 18));
                $rNo = inv_next_doc_number('RET', 'returns', 'return_number', substr($rWhen, 0, 10));
                $sale = one('SELECT * FROM sales WHERE id = ?', [$lastSaleId]);
                q("INSERT INTO returns (return_number, sale_id, reason, refund_total, cost_restocked, cost_written_off, processed_by, created_at)
                   VALUES (?, ?, 'Customer picked the wrong item', ?, ?, 0, ?, ?)",
                    [$rNo, $lastSaleId, $si['unit_price'], $si['unit_cost'], $adminId, $rWhen]);
                $retId = last_id();
                q('INSERT INTO return_items (return_id, sale_item_id, product_id, qty, unit_price, unit_cost, resellable, line_refund)
                   VALUES (?, ?, ?, 1, ?, ?, 1, ?)', [$retId, $si['id'], $si['product_id'], $si['unit_price'], $si['unit_cost'], $si['unit_price']]);
                inv_add_stock(['productId' => $si['product_id'], 'locationId' => $sale['location_id'], 'qty' => 1, 'unitCost' => (float) $si['unit_cost'],
                    'movementType' => 'return_in', 'referenceType' => 'return', 'referenceId' => $retId, 'userId' => $adminId, 'createdAt' => $rWhen]);
            }
        }

        // ---- Operating expenses (this month and last) ----
        $d0 = new DateTime('now');
        $lastMonth = new DateTime('first day of last month');
        $ym = function (DateTime $d, $dd) { return $d->format('Y-m') . '-' . str_pad((string) $dd, 2, '0', STR_PAD_LEFT); };
        $expenses = [
            [$d0, 1, 'rent', 'Shop rent — Nakasero', 2400000],
            [$lastMonth, 1, 'rent', 'Shop rent — Nakasero', 2400000],
            [$lastMonth, 28, 'salaries', 'Staff salaries (4 tills + 2 shelf staff)', 3200000],
            [$d0, 5, 'utilities', 'UMEME electricity (chillers) + NWSC water', 640000],
            [$d0, 7, 'transport', 'Delivery van fuel — supplier runs', 180000],
            [$d0, 9, 'packaging', 'Carrier bags and till rolls', 145000],
            [$d0, 12, 'maintenance', 'Chiller servicing and gas top-up', 320000],
            [$d0, 15, 'licences', 'KCCA trading licence instalment', 450000],
            [$lastMonth, 18, 'marketing', 'Radio spot — weekend offers', 250000],
            [$lastMonth, 22, 'misc', 'Weighing scale calibration', 60000],
        ];
        foreach ($expenses as [$d, $dd, $cat, $desc, $amt]) {
            q('INSERT INTO expenses (category, description, amount, expense_date, recorded_by) VALUES (?, ?, ?, ?, ?)',
                [$cat, $desc, $amt, $ym($d, $dd), $adminId]);
        }

        q("INSERT INTO audit_logs (user_id, username, action, entity_type, entity_id, new_values)
           VALUES (?, 'admin', 'seed', 'system', 'demo', '{\"note\":\"Demo data loaded\"}')", [$adminId]);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return true;
}

// CLI usage:  php seed.php          (seed only if empty)
//             php seed.php --force  (wipe and reseed)
if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === realpath(__FILE__)) {
    require __DIR__ . '/lib/database.php';
    require __DIR__ . '/lib/respond.php';
    require __DIR__ . '/lib/inventory.php';
    $force = in_array('--force', $argv, true);
    $done = seed_demo($force);
    echo $done ? "Seed complete.\n" : "Database already has data — run with --force to wipe and reseed.\n";
}
