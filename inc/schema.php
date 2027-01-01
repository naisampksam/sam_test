<?php
// Database tables. Safe to run more than once (CREATE TABLE IF NOT EXISTS).
declare(strict_types=1);

function schema_sql(): array
{
    return [
        "CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(60) NOT NULL UNIQUE,
            name VARCHAR(120) NOT NULL DEFAULT '',
            password_hash VARCHAR(255) NOT NULL,
            role VARCHAR(10) NOT NULL DEFAULT 'staff',
            active TINYINT(1) NOT NULL DEFAULT 1,
            perms TEXT NULL,
            caps TEXT NULL,
            session_version INT NOT NULL DEFAULT 0,
            last_login DATETIME NULL,
            created_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS settings (
            k VARCHAR(60) PRIMARY KEY,
            v TEXT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS gsm_options (
            id INT AUTO_INCREMENT PRIMARY KEY,
            label VARCHAR(40) NOT NULL,
            sort INT NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS products (
            id INT AUTO_INCREMENT PRIMARY KEY,
            gsm_id INT NOT NULL,
            name VARCHAR(150) NOT NULL,
            sizes VARCHAR(255) NOT NULL DEFAULT 'S,M,L,XL,XXL',
            sort INT NOT NULL DEFAULT 0,
            active TINYINT(1) NOT NULL DEFAULT 1,
            INDEX (gsm_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS product_colors (
            id INT AUTO_INCREMENT PRIMARY KEY,
            product_id INT NOT NULL,
            name VARCHAR(80) NOT NULL,
            hex VARCHAR(7) NOT NULL DEFAULT '',
            sort INT NOT NULL DEFAULT 0,
            active TINYINT(1) NOT NULL DEFAULT 1,
            INDEX (product_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS couriers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(80) NOT NULL,
            sort INT NOT NULL DEFAULT 0,
            active TINYINT(1) NOT NULL DEFAULT 1
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS custom_fields (
            id INT AUTO_INCREMENT PRIMARY KEY,
            label VARCHAR(80) NOT NULL,
            type VARCHAR(20) NOT NULL DEFAULT 'text',
            options TEXT NULL,
            scope VARCHAR(10) NOT NULL DEFAULT 'item',
            sort INT NOT NULL DEFAULT 0,
            active TINYINT(1) NOT NULL DEFAULT 1
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS orders (
            id INT AUTO_INCREMENT PRIMARY KEY,
            customer_id VARCHAR(80) NOT NULL DEFAULT '',
            customer_name VARCHAR(150) NOT NULL DEFAULT '',
            cust_seq INT NULL,
            ship_name VARCHAR(150) NOT NULL DEFAULT '',
            ship_phone VARCHAR(40) NOT NULL DEFAULT '',
            ship_address TEXT NULL,
            ship_pincode VARCHAR(12) NOT NULL DEFAULT '',
            slip_brand VARCHAR(100) NOT NULL DEFAULT '',
            print_hold TINYINT(1) NOT NULL DEFAULT 0,
            order_ref VARCHAR(80) NOT NULL DEFAULT '',
            ret_phone VARCHAR(40) NOT NULL DEFAULT '',
            ret_address TEXT NULL,
            ret_pincode VARCHAR(12) NOT NULL DEFAULT '',
            notes TEXT NULL,
            due_date DATE NULL,
            print_processed TINYINT(1) NOT NULL DEFAULT 0,
            print_processed_at DATETIME NULL,
            print_processed_by INT NULL,
            printed TINYINT(1) NOT NULL DEFAULT 0,
            printed_at DATETIME NULL,
            printed_by INT NULL,
            packed TINYINT(1) NOT NULL DEFAULT 0,
            packed_at DATETIME NULL,
            packed_by INT NULL,
            shipped TINYINT(1) NOT NULL DEFAULT 0,
            shipped_at DATETIME NULL,
            shipped_by INT NULL,
            courier VARCHAR(80) NOT NULL DEFAULT '',
            tracking_no VARCHAR(120) NOT NULL DEFAULT '',
            extra TEXT NULL,
            images_cleared_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            created_by INT NULL,
            updated_at DATETIME NULL,
            updated_by INT NULL,
            deleted_at DATETIME NULL,
            INDEX (customer_id),
            INDEX (created_at),
            INDEX (printed_at),
            INDEX (packed_at),
            INDEX (shipped_at),
            INDEX (due_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS order_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_id INT NOT NULL,
            sort INT NOT NULL DEFAULT 0,
            gsm VARCHAR(40) NOT NULL DEFAULT '',
            product VARCHAR(150) NOT NULL DEFAULT '',
            color VARCHAR(80) NOT NULL DEFAULT '',
            size VARCHAR(40) NOT NULL DEFAULT '',
            sub_order_id VARCHAR(80) NOT NULL DEFAULT '',
            item_type VARCHAR(12) NOT NULL DEFAULT 'print',
            quantity INT NOT NULL DEFAULT 1,
            length_m DECIMAL(8,2) NULL,
            plain TINYINT(1) NOT NULL DEFAULT 0,
            design_id INT NULL,
            design_name VARCHAR(200) NOT NULL DEFAULT '',
            front_print TEXT NULL,
            back_print TEXT NULL,
            chest_print TEXT NULL,
            neck_label_on TINYINT(1) NOT NULL DEFAULT 0,
            neck_label TEXT NULL,
            neck_done TINYINT(1) NOT NULL DEFAULT 0,
            neck_done_at DATETIME NULL,
            neck_done_by INT NULL,
            chest_logo_on TINYINT(1) NOT NULL DEFAULT 0,
            chest_logo TEXT NULL,
            logo_done TINYINT(1) NOT NULL DEFAULT 0,
            logo_done_at DATETIME NULL,
            logo_done_by INT NULL,
            custom_print TEXT NULL,
            front_size VARCHAR(40) NOT NULL DEFAULT '',
            back_size VARCHAR(40) NOT NULL DEFAULT '',
            chest_size VARCHAR(40) NOT NULL DEFAULT '',
            custom_size VARCHAR(40) NOT NULL DEFAULT '',
            extra TEXT NULL,
            printed TINYINT(1) NOT NULL DEFAULT 0,
            printed_at DATETIME NULL,
            printed_by INT NULL,
            created_at DATETIME NOT NULL,
            INDEX (order_id),
            INDEX (printed_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS quotations (
            id INT AUTO_INCREMENT PRIMARY KEY, number VARCHAR(30) NOT NULL, customer_name VARCHAR(150) NOT NULL DEFAULT '',
            customer_phone VARCHAR(40) NOT NULL DEFAULT '', total DECIMAL(12,2) NOT NULL DEFAULT 0, data MEDIUMTEXT NULL,
            created_by INT NULL, created_at DATETIME NOT NULL, INDEX (created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS tasks (
            id INT AUTO_INCREMENT PRIMARY KEY, title VARCHAR(200) NOT NULL, details TEXT NULL, kind VARCHAR(20) NOT NULL DEFAULT 'general',
            assigned_to INT NOT NULL, created_by INT NULL, priority VARCHAR(10) NOT NULL DEFAULT 'normal', due_date DATE NULL,
            status VARCHAR(10) NOT NULL DEFAULT 'todo', brief_link VARCHAR(500) NOT NULL DEFAULT '', result_link VARCHAR(500) NOT NULL DEFAULT '',
            extra TEXT NULL, started_at DATETIME NULL, done_at DATETIME NULL, created_at DATETIME NOT NULL, updated_at DATETIME NULL,
            INDEX (assigned_to, status), INDEX (due_date), INDEX (done_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS task_notes (
            id INT AUTO_INCREMENT PRIMARY KEY, task_id INT NOT NULL, user_id INT NULL, note TEXT NULL, status VARCHAR(10) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL, INDEX (task_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS task_blocks (
            id INT AUTO_INCREMENT PRIMARY KEY, task_id INT NOT NULL, uid VARCHAR(24) NOT NULL, pos INT NOT NULL DEFAULT 0,
            type VARCHAR(12) NOT NULL DEFAULT 'p', html MEDIUMTEXT NULL, checked TINYINT(1) NOT NULL DEFAULT 0, props TEXT NULL,
            updated_by INT NULL, updated_at DATETIME NULL, UNIQUE KEY task_uid (task_id, uid), INDEX (task_id, pos)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS task_files (
            id INT AUTO_INCREMENT PRIMARY KEY, task_id INT NOT NULL, filename VARCHAR(255) NOT NULL, original_name VARCHAR(255) NOT NULL DEFAULT '',
            uploaded_by INT NULL, created_at DATETIME NOT NULL, INDEX (task_id), INDEX (filename)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS stock_min (
            product_id INT NOT NULL, color VARCHAR(80) NOT NULL DEFAULT '', size VARCHAR(40) NOT NULL, qty INT NOT NULL DEFAULT 0,
            PRIMARY KEY (product_id, color, size)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS design_customers (
            design_id INT NOT NULL, customer_code VARCHAR(80) NOT NULL, created_at DATETIME NOT NULL,
            PRIMARY KEY (design_id, customer_code), INDEX (customer_code)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS push_subs (
            id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, endpoint_hash CHAR(64) NOT NULL, endpoint VARCHAR(1000) NOT NULL,
            p256dh VARCHAR(120) NOT NULL, auth VARCHAR(40) NOT NULL, ua VARCHAR(200) NOT NULL DEFAULT '', created_at DATETIME NOT NULL,
            last_ok DATETIME NULL, fails INT NOT NULL DEFAULT 0, UNIQUE KEY (endpoint_hash), INDEX (user_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS damages (
            id INT AUTO_INCREMENT PRIMARY KEY, damage_date DATE NOT NULL, kind VARCHAR(12) NOT NULL DEFAULT 'damage',
            stock_id INT NULL, gsm VARCHAR(40) NOT NULL DEFAULT '', product VARCHAR(150) NOT NULL DEFAULT '', color VARCHAR(80) NOT NULL DEFAULT '',
            size VARCHAR(40) NOT NULL DEFAULT '', qty INT NOT NULL DEFAULT 0, staff_id INT NULL, order_id INT NULL, note VARCHAR(255) NOT NULL DEFAULT '',
            created_by INT NULL, created_at DATETIME NOT NULL, deleted_at DATETIME NULL, deleted_by INT NULL,
            INDEX (damage_date), INDEX (staff_id, damage_date)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS production_batches (
            id INT AUTO_INCREMENT PRIMARY KEY, batch_date DATE NOT NULL, gsm VARCHAR(40) NOT NULL DEFAULT '', product VARCHAR(150) NOT NULL DEFAULT '',
            color VARCHAR(80) NOT NULL DEFAULT '', fabric_kg DECIMAL(10,3) NOT NULL DEFAULT 0, rib_kg DECIMAL(10,3) NOT NULL DEFAULT 0,
            pieces INT NOT NULL DEFAULT 0, sizes TEXT NULL, piece_g TEXT NULL, cut_waste_kg DECIMAL(10,3) NULL, other_waste_kg DECIMAL(10,3) NULL,
            cutting_cost DECIMAL(12,2) NULL, fabric_rate DECIMAL(10,2) NULL, rib_rate DECIMAL(10,2) NULL, cmt_cost DECIMAL(12,2) NULL,
            transport_cost DECIMAL(12,2) NULL, note VARCHAR(200) NOT NULL DEFAULT '',
            created_by INT NULL, created_at DATETIME NOT NULL, INDEX (gsm, product, color), INDEX (batch_date)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS ship_labels (
            id INT AUTO_INCREMENT PRIMARY KEY, courier VARCHAR(100) NOT NULL DEFAULT '', tracking_no VARCHAR(150) NOT NULL DEFAULT '',
            order_ref VARCHAR(80) NOT NULL DEFAULT '', contents TEXT NULL, ship_name VARCHAR(150) NOT NULL DEFAULT '',
            ship_phone VARCHAR(40) NOT NULL DEFAULT '', ship_address TEXT NULL, ship_pincode VARCHAR(12) NOT NULL DEFAULT '',
            slip_brand VARCHAR(150) NOT NULL DEFAULT '', ret_phone VARCHAR(40) NOT NULL DEFAULT '', ret_address TEXT NULL,
            ret_pincode VARCHAR(12) NOT NULL DEFAULT '', payment_type VARCHAR(10) NOT NULL DEFAULT 'prepaid', cod_amount DECIMAL(10,2) NULL,
            created_by INT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, INDEX (created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS temp_uploads (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            filename VARCHAR(100) NOT NULL,
            original_name VARCHAR(255) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            INDEX (user_id),
            INDEX (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS order_images (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_id INT NOT NULL,
            item_id INT NULL,
            filename VARCHAR(100) NOT NULL,
            original_name VARCHAR(255) NOT NULL DEFAULT '',
            kind VARCHAR(10) NOT NULL DEFAULT '',
            uploaded_by INT NULL,
            created_at DATETIME NOT NULL,
            INDEX (order_id),
            INDEX (item_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS designs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL,
            code VARCHAR(60) NOT NULL DEFAULT '',
            gsm VARCHAR(40) NOT NULL DEFAULT '',
            product VARCHAR(150) NOT NULL DEFAULT '',
            color VARCHAR(80) NOT NULL DEFAULT '',
            size VARCHAR(40) NOT NULL DEFAULT '',
            front_print TEXT NULL,
            back_print TEXT NULL,
            chest_print TEXT NULL,
            neck_label_on TINYINT(1) NOT NULL DEFAULT 0,
            neck_label TEXT NULL,
            custom_print TEXT NULL,
            front_size VARCHAR(40) NOT NULL DEFAULT '',
            back_size VARCHAR(40) NOT NULL DEFAULT '',
            chest_size VARCHAR(40) NOT NULL DEFAULT '',
            custom_size VARCHAR(40) NOT NULL DEFAULT '',
            extra TEXT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_by INT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NULL,
            INDEX (name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS design_images (
            id INT AUTO_INCREMENT PRIMARY KEY,
            design_id INT NOT NULL,
            filename VARCHAR(100) NOT NULL,
            original_name VARCHAR(255) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            INDEX (design_id),
            INDEX (filename)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        // Print-on-demand partners (companies that sell T-shirts that Looma prints and ships to their customers).
        "CREATE TABLE IF NOT EXISTS partners (
            id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(150) NOT NULL, code VARCHAR(80) NOT NULL, prefix VARCHAR(10) NOT NULL DEFAULT '',
            next_seq INT NOT NULL DEFAULT 1, active TINYINT(1) NOT NULL DEFAULT 1, phone VARCHAR(40) NOT NULL DEFAULT '',
            email VARCHAR(150) NOT NULL DEFAULT '', slip_brand VARCHAR(150) NOT NULL DEFAULT '', ret_phone VARCHAR(40) NOT NULL DEFAULT '',
            ret_address TEXT NULL, ret_pincode VARCHAR(12) NOT NULL DEFAULT '', courier VARCHAR(100) NOT NULL DEFAULT '',
            notes TEXT NULL, settings TEXT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NULL,
            UNIQUE KEY (code)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        // Partner logins: kept apart from staff users (a partner session can never open a staff page).
        "CREATE TABLE IF NOT EXISTS partner_users (
            id INT AUTO_INCREMENT PRIMARY KEY, partner_id INT NOT NULL, username VARCHAR(60) NOT NULL, name VARCHAR(120) NOT NULL DEFAULT '',
            password_hash VARCHAR(255) NOT NULL, active TINYINT(1) NOT NULL DEFAULT 1, session_version INT NOT NULL DEFAULT 0,
            last_login DATETIME NULL, created_at DATETIME NOT NULL, UNIQUE KEY (username), INDEX (partner_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        // Orders sent by a partner (portal or their shop); become a Looma order when the team accepts them.
        "CREATE TABLE IF NOT EXISTS partner_orders (
            id INT AUTO_INCREMENT PRIMARY KEY, partner_id INT NOT NULL, ref VARCHAR(60) NOT NULL, source VARCHAR(10) NOT NULL DEFAULT 'portal',
            ext_id VARCHAR(60) NULL, status VARCHAR(12) NOT NULL DEFAULT 'new', ship_name VARCHAR(150) NOT NULL DEFAULT '',
            ship_phone VARCHAR(40) NOT NULL DEFAULT '', ship_phone2 VARCHAR(40) NOT NULL DEFAULT '', ship_address TEXT NULL,
            landmark VARCHAR(200) NOT NULL DEFAULT '', ship_pincode VARCHAR(12) NOT NULL DEFAULT '', ship_email VARCHAR(150) NOT NULL DEFAULT '',
            payment_type VARCHAR(10) NOT NULL DEFAULT 'prepaid', cod_amount DECIMAL(10,2) NULL, courier VARCHAR(100) NOT NULL DEFAULT '',
            urgent TINYINT(1) NOT NULL DEFAULT 0, notes TEXT NULL, items TEXT NULL, order_id INT NULL,
            created_by INT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NULL, decided_by INT NULL, decided_at DATETIME NULL,
            reason VARCHAR(255) NOT NULL DEFAULT '',
            UNIQUE KEY (partner_id, ref), UNIQUE KEY (partner_id, ext_id), INDEX (status), INDEX (order_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        // A partner's own stock kept at Looma: returned (RTO) printed T-shirts, and blank T-shirts they send to be printed.
        "CREATE TABLE IF NOT EXISTS partner_stock (
            id INT AUTO_INCREMENT PRIMARY KEY, partner_id INT NOT NULL, kind VARCHAR(10) NOT NULL, design_id INT NOT NULL DEFAULT 0,
            design_name VARCHAR(200) NOT NULL DEFAULT '', gsm VARCHAR(40) NOT NULL DEFAULT '', product VARCHAR(150) NOT NULL DEFAULT '',
            color VARCHAR(80) NOT NULL DEFAULT '', size VARCHAR(40) NOT NULL DEFAULT '', qty INT NOT NULL DEFAULT 0, updated_at DATETIME NULL,
            UNIQUE KEY (partner_id, kind, design_id, gsm, product, color, size)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        // "Forgot password" on the partner portal: the partner asks from their phone, Looma staff check (call the
        // registered mobile) and approve, then only that same phone can set a new password. Token kept as a hash.
        "CREATE TABLE IF NOT EXISTS partner_resets (
            id INT AUTO_INCREMENT PRIMARY KEY, partner_user_id INT NOT NULL, partner_id INT NOT NULL, token_hash CHAR(64) NOT NULL,
            status VARCHAR(10) NOT NULL DEFAULT 'pending', ip VARCHAR(64) NOT NULL DEFAULT '', device VARCHAR(255) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL, decided_by INT NULL, decided_at DATETIME NULL, expires_at DATETIME NULL, used_at DATETIME NULL,
            UNIQUE KEY (token_hash), INDEX (status), INDEX (partner_user_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS partner_stock_moves (
            id INT AUTO_INCREMENT PRIMARY KEY, partner_id INT NOT NULL, stock_id INT NOT NULL, qty_change INT NOT NULL, reason VARCHAR(10) NOT NULL,
            partner_order_id INT NULL, order_id INT NULL, note VARCHAR(255) NOT NULL DEFAULT '', created_by INT NULL, created_at DATETIME NOT NULL,
            INDEX (partner_id), INDEX (stock_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        // A partner's account: charges for accepted orders, payments in (proof → team confirms), COD received for
        // them, payouts. Balance = credits − debits. Pending rows (proof not confirmed, payout not paid) don't count.
        // Bank check: credits from uploaded bank statements, matched to orders (their bill) or partner payments.
        // status: auto (matched by the app) · doubt (likely, a person checks) · done (checked by a person) · open · ignored
        "CREATE TABLE IF NOT EXISTS bank_txns (
            id INT AUTO_INCREMENT PRIMARY KEY, account VARCHAR(60) NOT NULL DEFAULT '', txn_date DATE NOT NULL, txn_time VARCHAR(12) NOT NULL DEFAULT '',
            particulars VARCHAR(500) NOT NULL DEFAULT '', ref VARCHAR(60) NOT NULL DEFAULT '', amount DECIMAL(12,2) NOT NULL, balance DECIMAL(14,2) NULL,
            kind VARCHAR(10) NOT NULL DEFAULT '', status VARCHAR(10) NOT NULL DEFAULT 'open', order_id INT NULL, bill_id INT NULL, ledger_id INT NULL,
            note VARCHAR(255) NOT NULL DEFAULT '', import_id INT NULL, matched_by INT NULL, matched_at DATETIME NULL, created_at DATETIME NOT NULL,
            UNIQUE KEY one_txn (account, txn_date, amount, ref, txn_time), INDEX (txn_date), INDEX (status), INDEX (order_id), INDEX (ledger_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        // Bank check: how much of one bank line went to each bill (one payment can pay two orders: ₹1,000 = ₹500 + ₹500)
        "CREATE TABLE IF NOT EXISTS bank_allocs (
            id INT AUTO_INCREMENT PRIMARY KEY, txn_id INT NOT NULL, bill_id INT NOT NULL, amount DECIMAL(12,2) NOT NULL,
            created_by INT NULL, created_at DATETIME NOT NULL, UNIQUE KEY one_alloc (txn_id, bill_id), INDEX (bill_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        // Bank check: a bill whose money did not come into the uploaded accounts (cash, another account, adjusted …).
        "CREATE TABLE IF NOT EXISTS bank_bill_marks (
            bill_id INT PRIMARY KEY, note VARCHAR(255) NOT NULL DEFAULT '', created_by INT NULL, created_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS bank_imports (
            id INT AUTO_INCREMENT PRIMARY KEY, account VARCHAR(60) NOT NULL DEFAULT '', file_name VARCHAR(200) NOT NULL DEFAULT '',
            date_from DATE NULL, date_to DATE NULL, credits INT NOT NULL DEFAULT 0, added INT NOT NULL DEFAULT 0, created_by INT NULL, created_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS partner_ledger (
            id INT AUTO_INCREMENT PRIMARY KEY, partner_id INT NOT NULL, kind VARCHAR(10) NOT NULL, amount DECIMAL(12,2) NOT NULL,
            status VARCHAR(10) NOT NULL DEFAULT 'ok', partner_order_id INT NULL, order_id INT NULL, bill_id INT NULL,
            ref VARCHAR(100) NOT NULL DEFAULT '', note VARCHAR(255) NOT NULL DEFAULT '', proof VARCHAR(100) NOT NULL DEFAULT '',
            created_by INT NULL, created_by_partner INT NULL, created_at DATETIME NOT NULL, done_by INT NULL, done_at DATETIME NULL,
            INDEX (partner_id, status), INDEX (order_id), INDEX (kind)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        // A partner's Shopify product (by its title) linked once to a saved design and T-shirt.
        "CREATE TABLE IF NOT EXISTS shop_links (
            id INT AUTO_INCREMENT PRIMARY KEY, partner_id INT NOT NULL, title_key VARCHAR(191) NOT NULL, title VARCHAR(255) NOT NULL DEFAULT '',
            design_id INT NOT NULL, gsm VARCHAR(40) NOT NULL DEFAULT '', product VARCHAR(150) NOT NULL DEFAULT '', created_by INT NULL, created_at DATETIME NOT NULL,
            UNIQUE KEY (partner_id, title_key)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS customers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(80) NOT NULL,
            name VARCHAR(150) NOT NULL DEFAULT '',
            ship_name VARCHAR(150) NOT NULL DEFAULT '',
            phone VARCHAR(40) NOT NULL DEFAULT '',
            address TEXT NULL,
            pincode VARCHAR(12) NOT NULL DEFAULT '',
            email VARCHAR(150) NOT NULL DEFAULT '',
            gstin VARCHAR(20) NOT NULL DEFAULT '',
            balance DECIMAL(12,2) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NULL,
            UNIQUE KEY (code),
            INDEX (phone),
            INDEX (name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS order_log (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_id INT NOT NULL,
            item_id INT NULL,
            user_id INT NULL,
            field VARCHAR(60) NOT NULL,
            old_value TEXT NULL,
            new_value TEXT NULL,
            created_at DATETIME NOT NULL,
            INDEX (order_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS estimates (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL DEFAULT '',
            customer VARCHAR(150) NOT NULL DEFAULT '',
            data MEDIUMTEXT NOT NULL,
            total_qty INT NOT NULL DEFAULT 0,
            price_per_pc DECIMAL(10,2) NOT NULL DEFAULT 0,
            total_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
            created_by INT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NULL,
            INDEX (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS stock_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(200) NOT NULL,
            sku VARCHAR(60) NOT NULL DEFAULT '',
            category VARCHAR(40) NOT NULL DEFAULT 'Blank T-shirt',
            gsm VARCHAR(40) NOT NULL DEFAULT '',
            product VARCHAR(150) NOT NULL DEFAULT '',
            color VARCHAR(80) NOT NULL DEFAULT '',
            size VARCHAR(40) NOT NULL DEFAULT '',
            unit VARCHAR(10) NOT NULL DEFAULT 'pcs',
            qty DECIMAL(12,2) NOT NULL DEFAULT 0,
            low_level DECIMAL(12,2) NOT NULL DEFAULT 0,
            cost_price DECIMAL(10,2) NOT NULL DEFAULT 0,
            sale_price DECIMAL(10,2) NOT NULL DEFAULT 0,
            hsn VARCHAR(20) NOT NULL DEFAULT '',
            gst_rate DECIMAL(5,2) NOT NULL DEFAULT 5,
            track TINYINT(1) NOT NULL DEFAULT 1,
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NULL,
            INDEX (gsm, product, color, size)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS stock_moves (
            id INT AUTO_INCREMENT PRIMARY KEY,
            stock_id INT NOT NULL,
            qty_change DECIMAL(12,2) NOT NULL,
            reason VARCHAR(20) NOT NULL,
            bill_id INT NULL,
            unit_cost DECIMAL(10,2) NULL,
            note VARCHAR(255) NOT NULL DEFAULT '',
            created_by INT NULL,
            created_at DATETIME NOT NULL,
            INDEX (stock_id), INDEX (bill_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS bills (
            id INT AUTO_INCREMENT PRIMARY KEY,
            type VARCHAR(10) NOT NULL DEFAULT 'invoice',
            number VARCHAR(40) NOT NULL,
            fy VARCHAR(9) NOT NULL DEFAULT '',
            seq INT NOT NULL DEFAULT 0,
            bill_date DATE NOT NULL,
            order_id INT NULL,
            customer_code VARCHAR(80) NOT NULL DEFAULT '',
            bill_name VARCHAR(150) NOT NULL DEFAULT '',
            bill_phone VARCHAR(40) NOT NULL DEFAULT '',
            bill_address TEXT NULL,
            bill_pincode VARCHAR(12) NOT NULL DEFAULT '',
            bill_gstin VARCHAR(20) NOT NULL DEFAULT '',
            bill_state VARCHAR(60) NOT NULL DEFAULT '',
            branding VARCHAR(10) NOT NULL DEFAULT 'looma',
            seller_name VARCHAR(150) NOT NULL DEFAULT '',
            seller_address TEXT NULL,
            seller_phone VARCHAR(40) NOT NULL DEFAULT '',
            seller_gstin VARCHAR(20) NOT NULL DEFAULT '',
            inter_state TINYINT(1) NOT NULL DEFAULT 0,
            subtotal DECIMAL(12,2) NOT NULL DEFAULT 0,
            discount DECIMAL(12,2) NOT NULL DEFAULT 0,
            taxable DECIMAL(12,2) NOT NULL DEFAULT 0,
            tax_total DECIMAL(12,2) NOT NULL DEFAULT 0,
            shipping DECIMAL(12,2) NOT NULL DEFAULT 0,
            round_off DECIMAL(6,2) NOT NULL DEFAULT 0,
            total DECIMAL(12,2) NOT NULL DEFAULT 0,
            paid DECIMAL(12,2) NOT NULL DEFAULT 0,
            status VARCHAR(10) NOT NULL DEFAULT 'final',
            converted_to INT NULL,
            converted_from INT NULL,
            share_token VARCHAR(32) NOT NULL DEFAULT '',
            notes TEXT NULL,
            created_by INT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NULL,
            UNIQUE KEY (number),
            INDEX (bill_date), INDEX (order_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS bill_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            bill_id INT NOT NULL,
            stock_id INT NULL,
            description VARCHAR(255) NOT NULL DEFAULT '',
            hsn VARCHAR(20) NOT NULL DEFAULT '',
            qty DECIMAL(12,2) NOT NULL DEFAULT 1,
            unit VARCHAR(10) NOT NULL DEFAULT 'pcs',
            rate DECIMAL(10,2) NOT NULL DEFAULT 0,
            gst_rate DECIMAL(5,2) NOT NULL DEFAULT 0,
            amount DECIMAL(12,2) NOT NULL DEFAULT 0,
            sort INT NOT NULL DEFAULT 0,
            INDEX (bill_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS bill_payments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            bill_id INT NOT NULL,
            amount DECIMAL(12,2) NOT NULL,
            mode VARCHAR(30) NOT NULL DEFAULT '',
            paid_on DATE NOT NULL,
            note VARCHAR(255) NOT NULL DEFAULT '',
            created_by INT NULL,
            created_at DATETIME NOT NULL,
            INDEX (bill_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS expenses (
            id INT AUTO_INCREMENT PRIMARY KEY,
            exp_date DATE NOT NULL,
            category VARCHAR(60) NOT NULL DEFAULT 'Other',
            description VARCHAR(255) NOT NULL DEFAULT '',
            vendor VARCHAR(150) NOT NULL DEFAULT '',
            amount DECIMAL(12,2) NOT NULL DEFAULT 0,
            gst_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
            mode VARCHAR(30) NOT NULL DEFAULT '',
            ref VARCHAR(80) NOT NULL DEFAULT '',
            created_by INT NULL,
            created_at DATETIME NOT NULL,
            INDEX (exp_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS staff_pay (
            user_id INT PRIMARY KEY,
            base_salary DECIMAL(10,2) NOT NULL DEFAULT 0,
            incentive_pct DECIMAL(5,2) NOT NULL DEFAULT 0,
            updated_at DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS salaries (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            month CHAR(7) NOT NULL,
            base_salary DECIMAL(10,2) NOT NULL DEFAULT 0,
            sales DECIMAL(12,2) NOT NULL DEFAULT 0,
            incentive_pct DECIMAL(5,2) NOT NULL DEFAULT 0,
            incentive DECIMAL(10,2) NOT NULL DEFAULT 0,
            allowance DECIMAL(10,2) NOT NULL DEFAULT 0,
            deduction DECIMAL(10,2) NOT NULL DEFAULT 0,
            advance DECIMAL(10,2) NOT NULL DEFAULT 0,
            net DECIMAL(10,2) NOT NULL DEFAULT 0,
            status VARCHAR(10) NOT NULL DEFAULT 'draft',
            paid_on DATE NULL,
            note VARCHAR(255) NOT NULL DEFAULT '',
            updated_by INT NULL,
            updated_at DATETIME NULL,
            UNIQUE KEY (user_id, month)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS login_attempts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ip VARCHAR(45) NOT NULL,
            created_at DATETIME NOT NULL,
            INDEX (ip, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];
}

function column_exists(PDO $pdo, string $table, string $col): bool
{
    $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $st->execute([$table, $col]);
    return (int)$st->fetchColumn() > 0;
}

/** Upgrades databases created by the first version (one product per order) to orders with items. */
function migrate(PDO $pdo): void
{
    // bank lines ticked for a bill before split payments: the whole line went to that bill (once)
    if (!$pdo->query("SELECT 1 FROM settings WHERE k = 'bank_allocs_filled'")->fetchColumn()) {
        $pdo->exec("INSERT IGNORE INTO bank_allocs (txn_id, bill_id, amount, created_by, created_at)
                    SELECT id, bill_id, amount, matched_by, COALESCE(matched_at, created_at) FROM bank_txns WHERE status = 'done' AND bill_id IS NOT NULL AND kind = 'order'");
        $pdo->exec("INSERT IGNORE INTO settings (k, v) VALUES ('bank_allocs_filled', '1')");
    }
    // 250 GSM French Terry: the colour “Brown” is now called “Brick” (same colour) — renamed once everywhere the name is
    // kept (catalogue, stock, minimum stock, orders, damages, production, products, partner orders / stock). Bills keep
    // the name they were made with.
    if (!$pdo->query("SELECT 1 FROM settings WHERE k = 'brick_rename'")->fetchColumn()) {
        $ft = "gsm LIKE '250%' AND product LIKE '%French Terry%' AND color = 'Brown'";
        $pdo->exec("UPDATE product_colors c JOIN products p ON p.id = c.product_id JOIN gsm_options g ON g.id = p.gsm_id
                    SET c.name = 'Brick' WHERE c.name = 'Brown' AND g.label LIKE '250%' AND p.name LIKE '%French Terry%'");
        $pdo->exec("UPDATE stock_items SET color = 'Brick', name = REPLACE(name, 'Brown', 'Brick') WHERE $ft");
        $pdo->exec("UPDATE stock_min m JOIN products p ON p.id = m.product_id JOIN gsm_options g ON g.id = p.gsm_id
                    SET m.color = 'Brick' WHERE m.color = 'Brown' AND g.label LIKE '250%' AND p.name LIKE '%French Terry%'");
        foreach (['order_items', 'damages', 'production_batches', 'partner_stock'] as $tb) {
            $pdo->exec("UPDATE $tb SET color = 'Brick' WHERE $ft");
        }
        $pdo->exec("UPDATE designs SET color = 'Brick' WHERE $ft");
        // colours kept inside products' extra (colours it comes in, Shopify colour names) and partner orders' lines
        $swap = function ($v) use (&$swap) {
            if (is_array($v)) {
                return array_map($swap, $v);
            }
            return $v === 'Brown' ? 'Brick' : $v;
        };
        foreach ($pdo->query("SELECT id, extra FROM designs WHERE extra LIKE '%\"Brown\"%'")->fetchAll() as $d) {
            $x = json_decode((string)$d['extra'], true);
            if (is_array($x)) {
                $pdo->prepare('UPDATE designs SET extra = ? WHERE id = ?')->execute([json_encode($swap($x), JSON_UNESCAPED_UNICODE), $d['id']]);
            }
        }
        foreach ($pdo->query("SELECT id, items FROM partner_orders WHERE items LIKE '%French Terry%' AND items LIKE '%Brown%'")->fetchAll() as $po) {
            $items = json_decode((string)$po['items'], true);
            if (!is_array($items)) {
                continue;
            }
            foreach ($items as &$it) {
                if (is_array($it) && ($it['color'] ?? '') === 'Brown' && str_contains((string)($it['product'] ?? ''), 'French Terry')) {
                    $it['color'] = 'Brick';
                }
            }
            unset($it);
            $pdo->prepare('UPDATE partner_orders SET items = ? WHERE id = ?')->execute([json_encode($items, JSON_UNESCAPED_UNICODE), $po['id']]);
        }
        $pdo->exec("INSERT IGNORE INTO settings (k, v) VALUES ('brick_rename', '1')");
    }
    // lines ticked before split payments were given whole to their bill: a bill keeps only its total, the rest of the
    // line is free again (₹1,000 ticked for a ₹500 bill → ₹500 left for the customer's other bill) — once
    if (!$pdo->query("SELECT 1 FROM settings WHERE k = 'bank_allocs_cap'")->fetchColumn()) {
        $pdo->exec("UPDATE bank_allocs a JOIN bills b ON b.id = a.bill_id SET a.amount = b.total WHERE b.total > 0 AND a.amount > b.total");
        $pdo->exec("INSERT IGNORE INTO settings (k, v) VALUES ('bank_allocs_cap', '1')");
    }
    // Brick's colour dot = the brick colour of the T-shirt photos (it was still Brown's #79472D) — once, only if unchanged
    if (!$pdo->query("SELECT 1 FROM settings WHERE k = 'brick_hex'")->fetchColumn()) {
        $pdo->exec("UPDATE product_colors c JOIN products p ON p.id = c.product_id JOIN gsm_options g ON g.id = p.gsm_id
                    SET c.hex = '#A4441C' WHERE c.name = 'Brick' AND g.label LIKE '250%' AND p.name LIKE '%French Terry%' AND (UPPER(c.hex) IN ('#79472D', '79472D') OR c.hex = '')");
        $pdo->exec("INSERT IGNORE INTO settings (k, v) VALUES ('brick_hex', '1')");
    }
    // Mars Polo is not offered to partners (Dec 2026): set once after the column exists — it can be ticked again on the product
    if (column_exists($pdo, 'products', 'partner') && !$pdo->query("SELECT 1 FROM settings WHERE k = 'partner_off_mars_polo'")->fetchColumn()) {
        $pdo->exec("UPDATE products SET partner = 0 WHERE REPLACE(LOWER(name), ' ', '') LIKE '%marspolo%'");
        $pdo->exec("INSERT IGNORE INTO settings (k, v) VALUES ('partner_off_mars_polo', '1')");
    }
    // 230 GSM Oversized Fit is no longer made (Dec 2026): switched off once — not deleted, so old orders, bills and stock keep it,
    // and it can be switched on again in Admin → Catalog.
    if (!$pdo->query("SELECT 1 FROM settings WHERE k = 'off_230_oversized'")->fetchColumn()) {
        $pdo->exec("UPDATE products p JOIN gsm_options g ON g.id = p.gsm_id SET p.active = 0 WHERE g.label LIKE '230%' AND p.name = 'Oversized Fit'");
        $pdo->exec("INSERT IGNORE INTO settings (k, v) VALUES ('off_230_oversized', '1')");
    }
    if (!column_exists($pdo, 'custom_fields', 'scope')) {
        $pdo->exec("ALTER TABLE custom_fields ADD scope VARCHAR(10) NOT NULL DEFAULT 'item' AFTER options");
    }
    if (!column_exists($pdo, 'order_images', 'item_id')) {
        $pdo->exec('ALTER TABLE order_images ADD item_id INT NULL AFTER order_id, ADD INDEX (item_id)');
    }
    if (!column_exists($pdo, 'order_log', 'item_id')) {
        $pdo->exec('ALTER TABLE order_log ADD item_id INT NULL AFTER order_id');
    }
    if (!column_exists($pdo, 'orders', 'ship_address')) {
        $pdo->exec("ALTER TABLE orders ADD ship_name VARCHAR(150) NOT NULL DEFAULT '' AFTER customer_id,
            ADD ship_phone VARCHAR(40) NOT NULL DEFAULT '' AFTER ship_name, ADD ship_address TEXT NULL AFTER ship_phone,
            ADD ship_pincode VARCHAR(12) NOT NULL DEFAULT '' AFTER ship_address");
    }
    if (!column_exists($pdo, 'order_items', 'plain')) {
        $pdo->exec('ALTER TABLE order_items ADD plain TINYINT(1) NOT NULL DEFAULT 0 AFTER quantity');
    }
    if (!column_exists($pdo, 'order_items', 'neck_label_on')) {
        $pdo->exec('ALTER TABLE order_items ADD neck_label_on TINYINT(1) NOT NULL DEFAULT 0 AFTER chest_print');
        $pdo->exec("UPDATE order_items SET neck_label_on = 1 WHERE neck_label IS NOT NULL AND neck_label <> ''");
    }
    if (!column_exists($pdo, 'order_items', 'design_id')) {
        $pdo->exec('ALTER TABLE order_items ADD design_id INT NULL AFTER plain');
    }
    // Fill the customer book from existing orders (latest address wins).
    if ((int)$pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn() === 0 && column_exists($pdo, 'orders', 'ship_address')) {
        $pdo->exec("INSERT INTO customers (code, name, phone, address, pincode, created_at)
                    SELECT o.customer_id, o.ship_name, o.ship_phone, o.ship_address, o.ship_pincode, o.created_at FROM orders o
                    WHERE o.customer_id <> '' AND o.deleted_at IS NULL
                      AND o.id = (SELECT MAX(o2.id) FROM orders o2 WHERE o2.customer_id = o.customer_id AND o2.deleted_at IS NULL)");
    }
    if (!column_exists($pdo, 'orders', 'slip_brand')) {
        $pdo->exec("ALTER TABLE orders ADD slip_brand VARCHAR(100) NOT NULL DEFAULT '' AFTER ship_pincode");
    }
    foreach ([
        ['order_items', 'sub_order_id', "VARCHAR(80) NOT NULL DEFAULT '' AFTER sort"],
        ['order_items', 'item_type', "VARCHAR(12) NOT NULL DEFAULT 'print' AFTER sub_order_id"],
        ['order_items', 'length_m', 'DECIMAL(8,2) NULL AFTER quantity'],
        ['orders', 'order_ref', "VARCHAR(80) NOT NULL DEFAULT '' AFTER slip_brand"],
        ['orders', 'ret_phone', "VARCHAR(40) NOT NULL DEFAULT '' AFTER order_ref"],
        ['orders', 'ret_address', 'TEXT NULL AFTER ret_phone'],
        ['orders', 'ret_pincode', "VARCHAR(12) NOT NULL DEFAULT '' AFTER ret_address"],
        ['designs', 'size', "VARCHAR(40) NOT NULL DEFAULT '' AFTER color"],
        ['orders', 'print_hold', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER slip_brand'],
        ['order_items', 'front_size', "VARCHAR(40) NOT NULL DEFAULT '' AFTER custom_print"],
        ['order_items', 'back_size', "VARCHAR(40) NOT NULL DEFAULT '' AFTER front_size"],
        ['order_items', 'chest_size', "VARCHAR(40) NOT NULL DEFAULT '' AFTER back_size"],
        ['order_items', 'custom_size', "VARCHAR(40) NOT NULL DEFAULT '' AFTER chest_size"],
        ['order_items', 'sleeve_print', 'TEXT NULL AFTER back_print'],
        ['order_items', 'sleeve_size', "VARCHAR(40) NOT NULL DEFAULT '' AFTER back_size"],
        ['designs', 'sleeve_print', 'TEXT NULL AFTER back_print'],
        ['designs', 'sleeve_size', "VARCHAR(40) NOT NULL DEFAULT '' AFTER back_size"],
        ['designs', 'front_size', "VARCHAR(40) NOT NULL DEFAULT '' AFTER custom_print"],
        ['designs', 'back_size', "VARCHAR(40) NOT NULL DEFAULT '' AFTER front_size"],
        ['designs', 'chest_size', "VARCHAR(40) NOT NULL DEFAULT '' AFTER back_size"],
        ['designs', 'custom_size', "VARCHAR(40) NOT NULL DEFAULT '' AFTER chest_size"],
        ['orders', 'customer_name', "VARCHAR(150) NOT NULL DEFAULT '' AFTER customer_id"],
        ['order_items', 'design_name', "VARCHAR(200) NOT NULL DEFAULT '' AFTER design_id"],
        ['orders', 'print_processed', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER due_date'],
        ['bills', 'share_token', "VARCHAR(32) NOT NULL DEFAULT '' AFTER converted_from"],
        ['order_items', 'neck_done', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER neck_label'],
        ['order_items', 'neck_done_at', 'DATETIME NULL AFTER neck_done'],
        ['order_items', 'neck_done_by', 'INT NULL AFTER neck_done_at'],
        ['order_items', 'chest_logo_on', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER neck_done_by'],
        ['order_items', 'chest_logo', 'TEXT NULL AFTER chest_logo_on'],
        ['order_items', 'logo_done', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER chest_logo'],
        ['order_items', 'logo_done_at', 'DATETIME NULL AFTER logo_done'],
        ['order_items', 'logo_done_by', 'INT NULL AFTER logo_done_at'],
        ['order_images', 'kind', "VARCHAR(10) NOT NULL DEFAULT '' AFTER original_name"],
        ['orders', 'print_processed_at', 'DATETIME NULL AFTER print_processed'],
        ['orders', 'print_processed_by', 'INT NULL AFTER print_processed_at'],
        ['orders', 'cust_seq', 'INT NULL AFTER customer_name'],
        ['customers', 'ship_name', "VARCHAR(150) NOT NULL DEFAULT '' AFTER name"],
        ['customers', 'email', "VARCHAR(150) NOT NULL DEFAULT '' AFTER pincode"],
        ['customers', 'gstin', "VARCHAR(20) NOT NULL DEFAULT '' AFTER email"],
        ['customers', 'balance', 'DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER gstin'],
        ['stock_items', 'track', 'TINYINT(1) NOT NULL DEFAULT 1 AFTER gst_rate'],
        ['order_items', 'rate', 'DECIMAL(10,2) NULL AFTER quantity'],
        ['products', 'price', 'DECIMAL(10,2) NULL AFTER sizes'],
        ['products', 'price_tiers', "VARCHAR(255) NOT NULL DEFAULT '' AFTER price"],
        ['order_items', 'print_spec', 'TEXT NULL AFTER custom_size'],
        ['order_items', 'print_rate', 'DECIMAL(10,2) NULL AFTER rate'],
        ['bills', 'auto', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER order_id'],
        ['bills', 'no_stock', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER auto'],
        ['orders', 'ship_email', "VARCHAR(150) NOT NULL DEFAULT '' AFTER ship_pincode"],
        ['orders', 'payment_type', "VARCHAR(10) NOT NULL DEFAULT '' AFTER ship_email"],
        ['orders', 'cod_amount', 'DECIMAL(10,2) NULL AFTER payment_type'],
        ['orders', 'proof_needed', "VARCHAR(10) NOT NULL DEFAULT '' AFTER cod_amount"],
        ['orders', 'production', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER due_date'],
        ['orders', 'print_methods', 'VARCHAR(60) NULL AFTER production'],
        ['orders', 'print_received', 'TEXT NULL AFTER print_methods'],
        ['orders', 'pp_reason', "VARCHAR(255) NOT NULL DEFAULT '' AFTER print_processed_by"],
        ['orders', 'pp_reason_by', 'INT NULL AFTER pp_reason'],
        ['orders', 'pp_reason_at', 'DATETIME NULL AFTER pp_reason_by'],
        // Shopify (partner's shop sends orders by webhook; no access to their store)
        ['partners', 'shop_on', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER settings'],
        ['partners', 'shop_token', "VARCHAR(40) NOT NULL DEFAULT '' AFTER shop_on"],
        ['partners', 'shop_secret', "VARCHAR(200) NOT NULL DEFAULT '' AFTER shop_token"],
        ['partners', 'shop_from', 'INT NULL AFTER shop_secret'],
        ['partners', 'shop_seen_at', 'DATETIME NULL AFTER shop_from'],
        ['partner_orders', 'ext_no', 'INT NULL AFTER ext_id'],
        ['partner_orders', 'raw', 'MEDIUMTEXT NULL AFTER items'],
        // change requests after Looma accepted the order
        ['partner_orders', 'change_req', 'TEXT NULL AFTER reason'],
        ['partner_orders', 'change_state', "VARCHAR(10) NOT NULL DEFAULT '' AFTER change_req"],
        ['partner_orders', 'change_at', 'DATETIME NULL AFTER change_state'],
        ['partner_orders', 'change_reply', "VARCHAR(255) NOT NULL DEFAULT '' AFTER change_at"],
        // money: prices (settings JSON), how they pay, GST
        ['partners', 'gstin', "VARCHAR(20) NOT NULL DEFAULT '' AFTER email"],
        ['partners', 'gst_add', 'TINYINT(1) NOT NULL DEFAULT 1 AFTER gstin'],
        ['partners', 'pay_mode', "VARCHAR(10) NOT NULL DEFAULT 'credit' AFTER gst_add"],
        ['partners', 'credit_limit', 'DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER pay_mode'],
        ['partners', 'credit_days', 'INT NOT NULL DEFAULT 15 AFTER credit_limit'],
        ['partner_orders', 'bill_id', 'INT NULL AFTER order_id'],
        ['partner_orders', 'rto_at', 'DATETIME NULL AFTER bill_id'],
        // partners who sign up themselves wait for Looma's approval
        ['partners', 'approval', "VARCHAR(10) NOT NULL DEFAULT 'approved' AFTER active"],
        ['partner_orders', 'bulk', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER urgent'],
        ['partner_orders', 'bulk_ship', 'DECIMAL(10,2) NULL AFTER bulk'],
        // the courier label a partner booked themselves (PDF or picture in uploads/)
        ['partner_orders', 'label_file', "VARCHAR(100) NOT NULL DEFAULT '' AFTER courier"],
        ['partners', 'signup_note', 'TEXT NULL AFTER notes'],
        // when the partner ticked “I agree” to the Terms & Conditions (and which version)
        ['partners', 'terms_at', 'DATETIME NULL AFTER signup_note'],
        // GST % typed on one order for its print-only / DTF lines (empty = the Settings default, 18%)
        ['bills', 'print_gst', 'DECIMAL(5,2) NULL'],
        // 0 = this product is not offered to print-on-demand partners (staff orders still use it)
        ['products', 'partner', 'TINYINT(1) NOT NULL DEFAULT 1 AFTER active'],
        ['partners', 'terms_ver', "VARCHAR(20) NOT NULL DEFAULT '' AFTER terms_at"],
        // wrong passwords in a row on one partner login → locked for 15 minutes (password guessing)
        ['partner_users', 'fail_count', 'INT NOT NULL DEFAULT 0'],
        ['partner_users', 'locked_until', 'DATETIME NULL'],
        ['tasks', 'needs_review', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER priority'],
        ['orders', 'photo_sent_at', 'DATETIME NULL AFTER proof_needed'],
        ['orders', 'photo_sent_by', 'INT NULL AFTER photo_sent_at'],
        ['orders', 'video_sent_at', 'DATETIME NULL AFTER photo_sent_by'],
        ['orders', 'video_sent_by', 'INT NULL AFTER video_sent_at'],
        ['users', 'job', "VARCHAR(30) NOT NULL DEFAULT 'production' AFTER role"],
        ['users', 'job_title', "VARCHAR(80) NOT NULL DEFAULT '' AFTER job"],
        ['production_batches', 'cut_waste_kg', 'DECIMAL(10,3) NULL AFTER piece_g'],
        ['production_batches', 'other_waste_kg', 'DECIMAL(10,3) NULL AFTER cut_waste_kg'],
        ['production_batches', 'cutting_cost', 'DECIMAL(12,2) NULL AFTER other_waste_kg'],
        ['production_batches', 'fabric_rate', 'DECIMAL(10,2) NULL AFTER cutting_cost'],
        ['production_batches', 'rib_rate', 'DECIMAL(10,2) NULL AFTER fabric_rate'],
        ['production_batches', 'cmt_cost', 'DECIMAL(12,2) NULL AFTER rib_rate'],
        ['production_batches', 'transport_cost', 'DECIMAL(12,2) NULL AFTER cmt_cost'],
        ['bills', 'ship_gst', 'DECIMAL(5,2) NOT NULL DEFAULT 0 AFTER shipping'],
        ['order_items', 'neck_rate', 'DECIMAL(10,2) NULL AFTER print_rate'],
        ['ship_labels', 'ship_email', "VARCHAR(150) NOT NULL DEFAULT '' AFTER ship_name"],
        ['tasks', 'icon', "VARCHAR(16) NOT NULL DEFAULT '' AFTER title"],
        ['tasks', 'body_rev', 'INT NOT NULL DEFAULT 0 AFTER extra'],
        ['task_notes', 'block_uid', "VARCHAR(24) NOT NULL DEFAULT '' AFTER task_id"],
        ['users', 'track_perf', 'TINYINT(1) NOT NULL DEFAULT 1 AFTER job_title'],
    ] as [$t, $c, $def]) {
        if (!column_exists($pdo, $t, $c)) {
            $pdo->exec("ALTER TABLE $t ADD $c $def");
            if ($c === 'item_type') {
                $pdo->exec("UPDATE order_items SET item_type = 'plain' WHERE plain = 1");
            }
            if ($t === 'order_items' && $c === 'front_size') {
                // Print size now sits next to each print place; retire the old single "Print size" field (data is kept).
                $pdo->exec("UPDATE custom_fields SET active = 0 WHERE label = 'Print size' AND type = 'select'");
            }
            if ($t === 'customers' && $c === 'ship_name') {
                // The customer book's name was the ship-to name. Move it there: "Customer name" is now the customer's own
                // (brand) name, printed under "Return to" on labels, and starts empty until someone enters it.
                $pdo->exec("UPDATE customers SET ship_name = name, name = ''");
            }
            if ($c === 'design_name') {
                // Name the saved design on items that used one before this column existed.
                $pdo->exec("UPDATE order_items it JOIN designs d ON d.id = it.design_id
                            SET it.design_name = IF(d.code <> '', CONCAT(d.name, ' · ', d.code), d.name)");
            }
            if ($c === 'cust_seq') {
                // Number existing orders per customer per day: C101-1, C101-2 … in the order they were created.
                $seen = [];
                $st = $pdo->prepare('UPDATE orders SET cust_seq = ? WHERE id = ?');
                foreach ($pdo->query("SELECT id, customer_id, DATE(created_at) d FROM orders WHERE customer_id <> '' AND deleted_at IS NULL ORDER BY id") as $r) {
                    $k = mb_strtolower($r['customer_id']) . '|' . $r['d'];
                    $seen[$k] = ($seen[$k] ?? 0) + 1;
                    $st->execute([$seen[$k], $r['id']]);
                }
            }
        }
    }
    if (!column_exists($pdo, 'orders', 'images_cleared_at')) {
        $pdo->exec('ALTER TABLE orders ADD images_cleared_at DATETIME NULL AFTER extra');
    }
    if (column_exists($pdo, 'orders', 'product')) {
        $pdo->beginTransaction();
        foreach ($pdo->query('SELECT * FROM orders WHERE id NOT IN (SELECT order_id FROM order_items)')->fetchAll(PDO::FETCH_ASSOC) as $o) {
            $pdo->prepare('INSERT INTO order_items (order_id, gsm, product, color, size, quantity, front_print, back_print, chest_print, neck_label,
                           custom_print, extra, printed, printed_at, printed_by, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$o['id'], $o['gsm'], $o['product'], $o['color'], $o['size'], $o['quantity'], $o['front_print'], $o['back_print'],
                    $o['chest_print'], $o['neck_label'], $o['custom_print'], $o['extra'], $o['printed'], $o['printed_at'], $o['printed_by'], $o['created_at']]);
            $pdo->prepare('UPDATE order_images SET item_id = ? WHERE order_id = ?')->execute([$pdo->lastInsertId(), $o['id']]);
        }
        $pdo->commit();
        // ALTER commits implicitly in MySQL, so it runs after the data copy is committed.
        foreach (['gsm', 'product', 'color', 'size', 'quantity', 'front_print', 'back_print', 'chest_print', 'neck_label', 'custom_print'] as $c) {
            $pdo->exec("ALTER TABLE orders DROP COLUMN $c");
        }
    }
    // Once: the A5 print size (between Logo / pocket and A4) — ₹60 for 1–9 pieces, ₹45 for 10+. Other prices stay as they are.
    if (!$pdo->query("SELECT 1 FROM settings WHERE k = 'print_a5_added'")->fetchColumn()) {
        $pp = json_decode((string)($pdo->query("SELECT v FROM settings WHERE k = 'print_prices'")->fetchColumn() ?: ''), true);
        if (is_array($pp) && $pp && !array_filter(array_keys($pp), fn($k) => strtoupper((string)$k) === 'A5')) {
            $out = [];
            foreach ($pp as $k => $v) {
                $out[$k] = $v;
                if (strtoupper((string)$k) === 'A4') {
                    $out['A5'] = [60, 45];
                }
            }
            $out += ['A5' => [60, 45]];
            $pdo->prepare("UPDATE settings SET v = ? WHERE k = 'print_prices'")->execute([json_encode($out, JSON_UNESCAPED_UNICODE)]);
        }
        $ps = $pdo->query("SELECT v FROM settings WHERE k = 'print_sizes'")->fetchColumn();
        if ($ps !== false && !preg_match('/(^|,)\s*A5\b/i', (string)$ps)) {
            $parts = array_map('trim', explode(',', (string)$ps));
            $at = null;
            foreach ($parts as $i => $x) {
                if (preg_match('/^A4\b/i', $x)) {
                    $at = $i + 1;
                }
            }
            array_splice($parts, $at ?? count($parts), 0, ['A5 (6×8)']);
            $pdo->prepare("UPDATE settings SET v = ? WHERE k = 'print_sizes'")->execute([implode(', ', $parts)]);
        }
        $pdo->prepare('INSERT IGNORE INTO settings (k, v) VALUES (?, ?)')->execute(['print_a5_added', date('Y-m-d H:i:s')]);
    }
    // Once: the A6 print size (between Pocket / Logo and A5) — ₹40 for 1–9 pieces, ₹30 for 10+; A5 becomes ₹60 / ₹50.
    if (!$pdo->query("SELECT 1 FROM settings WHERE k = 'print_a6_added'")->fetchColumn()) {
        $pp = json_decode((string)($pdo->query("SELECT v FROM settings WHERE k = 'print_prices'")->fetchColumn() ?: ''), true);
        if (is_array($pp) && $pp) {
            $out = [];
            $hasA6 = (bool)array_filter(array_keys($pp), fn($k) => strtoupper((string)$k) === 'A6');
            foreach ($pp as $k => $v) {
                $out[$k] = strtoupper((string)$k) === 'A5' ? [60, 50] : $v;
                if (strtoupper((string)$k) === 'A5' && !$hasA6) {
                    $out['A6'] = [40, 30];
                }
            }
            $out += ['A6' => [40, 30]];
            $pdo->prepare("UPDATE settings SET v = ? WHERE k = 'print_prices'")->execute([json_encode($out, JSON_UNESCAPED_UNICODE)]);
        }
        $ps = $pdo->query("SELECT v FROM settings WHERE k = 'print_sizes'")->fetchColumn();
        if ($ps !== false && !preg_match('/(^|,)\s*A6\b/i', (string)$ps)) {
            $parts = array_map('trim', explode(',', (string)$ps));
            $at = null;
            foreach ($parts as $i => $x) {
                if (preg_match('/^A5\b/i', $x)) {
                    $at = $i + 1;
                }
            }
            array_splice($parts, $at ?? count($parts), 0, ['A6 (4×6)']);
            $pdo->prepare("UPDATE settings SET v = ? WHERE k = 'print_sizes'")->execute([implode(', ', $parts)]);
        }
        $pdo->prepare('INSERT IGNORE INTO settings (k, v) VALUES (?, ?)')->execute(['print_a6_added', date('Y-m-d H:i:s')]);
    }
    // Once: partner orders whose Looma order was deleted before this was handled — the partner sees them
    // “Cancelled by Looma” and gets back what they were charged (kept when the order had shipped).
    if (!$pdo->query("SELECT 1 FROM settings WHERE k = 'partner_deleted_fixed'")->fetchColumn()) {
        try {
            if ($pdo->query("SHOW TABLES LIKE 'partner_orders'")->fetchColumn()) {
                require_once __DIR__ . '/partner_money.php';
                foreach ($pdo->query("SELECT o.id, o.shipped FROM partner_orders po JOIN orders o ON o.id = po.order_id WHERE po.status = 'accepted' AND o.deleted_at IS NOT NULL")->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    partner_order_deleted((int)$r['id'], (bool)$r['shipped']);
                }
            }
            $pdo->prepare('INSERT IGNORE INTO settings (k, v) VALUES (?, ?)')->execute(['partner_deleted_fixed', date('Y-m-d H:i:s')]);
        } catch (Throwable $e) {
            error_log('Looma: deleted partner orders not fixed: ' . $e->getMessage());
        }
    }
    // Orders made before automatic bills were switched on: their bills never take stock again (it was already counted).
    $pdo->prepare('INSERT IGNORE INTO settings (k, v) VALUES (?, ?)')->execute(['auto_bill_since', date('Y-m-d H:i:s')]);
    // Once: saved designs belong to the customers who already ordered them (more can be linked on the design).
    if (!$pdo->query("SELECT 1 FROM settings WHERE k = 'design_customers_from_orders'")->fetchColumn()) {
        $pdo->exec("INSERT IGNORE INTO design_customers (design_id, customer_code, created_at)
                    SELECT DISTINCT it.design_id, o.customer_id, NOW() FROM order_items it JOIN orders o ON o.id = it.order_id
                    JOIN designs d ON d.id = it.design_id WHERE o.deleted_at IS NULL AND o.customer_id <> ''");
        $pdo->prepare('INSERT IGNORE INTO settings (k, v) VALUES (?, ?)')->execute(['design_customers_from_orders', date('Y-m-d H:i:s')]);
    }
    // Once: proforma invoices now count as real bills, so open proformas take their stock now (as a tax invoice would have).
    if (!$pdo->query("SELECT 1 FROM settings WHERE k = 'proforma_counts'")->fetchColumn()) {
        $lines = $pdo->query("SELECT b.id, b.number, i.stock_id, i.qty FROM bills b JOIN bill_items i ON i.bill_id = b.id
                              WHERE b.type = 'proforma' AND b.status = 'final' AND b.converted_to IS NULL AND b.no_stock = 0 AND i.stock_id IS NOT NULL")->fetchAll();
        $upd = $pdo->prepare('UPDATE stock_items SET qty = qty - ? WHERE id = ?');
        $mv = $pdo->prepare("INSERT INTO stock_moves (stock_id, qty_change, reason, bill_id, note, created_at) VALUES (?, ?, 'bill', ?, ?, ?)");
        foreach ($lines as $l) {
            $upd->execute([$l['qty'], $l['stock_id']]);
            $mv->execute([$l['stock_id'], -(float)$l['qty'], $l['id'], $l['number'] . ' (proforma counts as a bill)', date('Y-m-d H:i:s')]);
        }
        $pdo->prepare('INSERT IGNORE INTO settings (k, v) VALUES (?, ?)')->execute(['proforma_counts', date('Y-m-d H:i:s')]);
    }
    // Once: the print method is now asked per print place, so the old item-level "Print method" dropdown is retired (data kept).
    if (!$pdo->query("SELECT 1 FROM settings WHERE k = 'print_method_per_place'")->fetchColumn()) {
        $pdo->exec("UPDATE custom_fields SET active = 0 WHERE label = 'Print method' AND scope = 'item'");
        $pdo->prepare('INSERT IGNORE INTO settings (k, v) VALUES (?, ?)')->execute(['print_method_per_place', date('Y-m-d H:i:s')]);
    }
    // Once: quantity prices from the Catalog 2026 price charts (for products that have none yet).
    if (!$pdo->query("SELECT 1 FROM settings WHERE k = 'catalog_2026_tiers'")->fetchColumn()) {
        $st = $pdo->prepare("UPDATE products p JOIN gsm_options g ON g.id = p.gsm_id SET p.price_tiers = ? WHERE g.label = ? AND p.name = ? AND p.price_tiers = ''");
        foreach (CATALOG_2026_TIERS as [$gsm, $name, $tiers]) {
            $st->execute([$tiers, $gsm, $name]);
        }
        $pdo->prepare('INSERT IGNORE INTO settings (k, v) VALUES (?, ?)')->execute(['catalog_2026_tiers', date('Y-m-d H:i:s')]);
    }
    // Once: products = exactly the Looma Catalog 2026, and stock starts from zero (added by hand).
    if (!$pdo->query("SELECT 1 FROM settings WHERE k = 'catalog_2026_reset'")->fetchColumn()) {
        reset_to_catalog_2026($pdo);
        $pdo->prepare('INSERT IGNORE INTO settings (k, v) VALUES (?, ?)')->execute(['catalog_2026_reset', date('Y-m-d H:i:s')]);
    }
    // Once: the Tasks page is now given per person. Staff who already worked on tasks (video editor, marketing …,
    // or who give tasks) keep it; the orders team get a work score instead.
    if (!$pdo->query("SELECT 1 FROM settings WHERE k = 'task_page_caps'")->fetchColumn()) {
        $st = $pdo->prepare('UPDATE users SET caps = ? WHERE id = ?');
        foreach ($pdo->query("SELECT id, job, caps FROM users WHERE role <> 'admin'")->fetchAll() as $u) {
            $caps = json_decode($u['caps'] ?: '{}', true) ?: [];
            if ($u['job'] !== 'production' || !empty($caps['tasks'])) {
                $caps['task_page'] = 1;
                $st->execute([json_encode($caps), $u['id']]);
            }
        }
        $pdo->prepare('INSERT IGNORE INTO settings (k, v) VALUES (?, ?)')->execute(['task_page_caps', date('Y-m-d H:i:s')]);
    }
    // Embroidery → DST is back in the app: on for every staff member once (the admin can untick it per person).
    if (!$pdo->query("SELECT 1 FROM settings WHERE k = 'embroidery_caps'")->fetchColumn()) {
        $st = $pdo->prepare('UPDATE users SET caps = ? WHERE id = ?');
        foreach ($pdo->query("SELECT id, caps FROM users WHERE role <> 'admin'")->fetchAll() as $u) {
            $caps = json_decode($u['caps'] ?: '{}', true) ?: [];
            $caps['embroidery'] = 1;
            $st->execute([json_encode($caps), $u['id']]);
        }
        $pdo->prepare('INSERT IGNORE INTO settings (k, v) VALUES (?, ?)')->execute(['embroidery_caps', date('Y-m-d H:i:s')]);
    }
}

/**
 * Make the products exactly the Looma Catalog 2026 (with their 1–10 piece prices) and clear all stock.
 * Orders and bills keep their text; bill lines simply no longer point at a stock item.
 */
function reset_to_catalog_2026(PDO $pdo): void
{
    require_once __DIR__ . '/catalog_import.php';
    $pdo->exec('DELETE FROM product_colors');
    $pdo->exec('DELETE FROM products');
    $pdo->exec('DELETE FROM gsm_options');
    import_catalog_text($pdo, sample_catalog_text(), false);
    $price = $pdo->prepare('UPDATE products p JOIN gsm_options g ON g.id = p.gsm_id SET p.price = ? WHERE g.label = ? AND p.name = ?');
    foreach (CATALOG_2026_PRICES as [$gsm, $name, $p]) {
        $price->execute([$p, $gsm, $name]);
    }
    $tiers = $pdo->prepare('UPDATE products p JOIN gsm_options g ON g.id = p.gsm_id SET p.price_tiers = ? WHERE g.label = ? AND p.name = ?');
    foreach (CATALOG_2026_TIERS as [$gsm, $name, $t]) {
        $tiers->execute([$t, $gsm, $name]);
    }
    $pdo->exec('UPDATE bill_items SET stock_id = NULL');
    $pdo->exec('DELETE FROM stock_moves');
    $pdo->exec('DELETE FROM stock_items');
    $pdo->exec("DELETE FROM settings WHERE k IN ('ship_items', 'import_unmatched')");
}

/** Selling price per piece (1–10 pcs) from the Looma Catalog 2026, before GST. */
const CATALOG_2026_PRICES = [
    ['250 GSM', 'Oversized Fit - French Terry', 290],
    ['250 GSM', 'Oversized Fit - Acid Wash', 358],
    ['250 GSM', 'Fullsleeve Oversized Fit', 388],
    ['190 GSM', 'Oversized Fit', 245],
    ['190 GSM', 'Regular Fit - Single Jersey', 210],
];

/** Quantity prices from the Catalog 2026 price charts: "from qty:price per piece" (the base price is for 1 piece). */
const CATALOG_2026_TIERS = [
    ['250 GSM', 'Oversized Fit - French Terry', '10:265, 25:260, 50:255, 100:250'],
    ['250 GSM', 'Oversized Fit - Acid Wash', '10:310, 25:305, 50:300, 100:295'],
    ['250 GSM', 'Fullsleeve Oversized Fit', '10:350, 25:345, 50:340, 100:335'],
    ['190 GSM', 'Oversized Fit', '10:230, 25:225, 100:220'],
    ['190 GSM', 'Regular Fit - Single Jersey', '10:198, 50:192'],
];

/** Starter data. Replace the sample catalog from Admin -> Catalog (bulk import supported). */
function seed_data(PDO $pdo): void
{
    $settings = [
        'company_name' => 'Looma Apparels', 'dispatch_days' => '2', 'skip_sundays' => '1',
        'slip_brand' => 'Looma Apparels',
        'print_sizes' => 'A2 (16×22), A3 (11×16), A4 (8×11), A5 (6×8), Logo (2.5×2.5), Custom',
        // DTF printing charges (Catalog 2026): size → [1–9 pieces, 10+ pieces], per print.
        'print_prices' => '{"A2":[200,175],"A3":[135,100],"A4":[95,70],"A5":[60,50],"A6":[40,30],"Logo":[20,10],"Roll":[240,240]}',
        'slip_ret_phone' => '8089963691',
        'slip_ret_address' => 'Watani Complex, Kizhisseri, Malappuram',
        'slip_ret_pincode' => '673641',
        'wa_confirm' => "Hi {name}, thank you for your order with {brand}! 🙏\nOrder {order}: {items}.\nWe will dispatch it by {dispatch}.",
        'wa_shipped' => "Hi {name}, your {brand} order {order} has been shipped via {courier} 🚚\nTracking number: {tracking}\nThank you for shopping with us!",
    ];
    $st = $pdo->prepare('INSERT IGNORE INTO settings (k, v) VALUES (?, ?)');
    foreach ($settings as $k => $v) {
        $st->execute([$k, $v]);
    }

    if ((int)$pdo->query('SELECT COUNT(*) FROM couriers')->fetchColumn() === 0) {
        $st = $pdo->prepare('INSERT INTO couriers (name, sort) VALUES (?, ?)');
        foreach (['Delhivery', 'India Post', 'Ekart', 'Nova Travels', 'Gokulam', 'Professional',
                     'DTDC', 'Blue Dart', 'Ecom Express', 'Speed & Safe', 'Hand delivery / Pickup'] as $i => $c) {
            $st->execute([$c, $i]);
        }
    }

    if ((int)$pdo->query('SELECT COUNT(*) FROM custom_fields')->fetchColumn() === 0) {
        $st = $pdo->prepare("INSERT INTO custom_fields (label, type, options, scope, sort) VALUES (?, ?, ?, 'item', ?)");
        $st->execute(['Print method', 'select', 'DTF, Puff Print, HD / High Density, Embroidery, Screen Print', 1]);
    }

    if ((int)$pdo->query('SELECT COUNT(*) FROM gsm_options')->fetchColumn() === 0) {
        require_once __DIR__ . '/catalog_import.php';
        import_catalog_text($pdo, sample_catalog_text(), false);
    }
}

function sample_catalog_text(): string
{
    // Looma Apparels Catalog 2026 (ready stock).
    // Format: GSM | Product | Colors (comma separated, optional #hex) | Sizes (comma separated)
    return <<<TXT
250 GSM | Oversized Fit - French Terry | Black #131313, Royal Blue #083D8A, Lavender #684BA2, Red #C52E2E, Green #24572A, White #F2EAEA, Beige #EBE6D4, Brick #A4441C, Navy Blue #1F273A | XS, S, M, L, XL, XXL
250 GSM | Oversized Fit - Acid Wash | Black #313131, Green #24572A, Royal Blue #083D8A | XS, S, M, L, XL, XXL
250 GSM | Fullsleeve Oversized Fit | Black #131313 | XS, S, M, L, XL, XXL
190 GSM | Oversized Fit | Black #131313, White #F2EAEA | XS, S, M, L, XL, XXL
190 GSM | Regular Fit - Single Jersey | Black #000000, White #FFFFFF, Red #DB0C0C | XS, S, M, L, XL, XXL
TXT;
}
