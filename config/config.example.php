<?php
/*
 * TEMPLATE. Copy this file to config/config.php and fill in the secrets (database password, API token,
 * mail password). config/config.php itself is never committed to git.
 */
/**
 * eTiket configuration.
 *
 * Copy this file, adjust the values for your environment, and never commit
 * real production credentials. On a default Laragon install MySQL runs on
 * 127.0.0.1:3306 with user "root" and an empty password.
 */
return [
    'db' => [
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'name'    => 'eticket',
        'user'    => 'root',
        'pass'    => '',
        'charset' => 'utf8mb4',
    ],

    // Where a staff ID + password is checked when System settings > Sign-in source is not
    // "eTiket password". Fill these in once Bahagian Teknologi Maklumat confirms the source.
    'auth' => [
        'ldap' => [
            'host'       => '',                       // e.g. 'ldap://dc1.mbas.gov.my'
            'port'       => 389,
            'bind_dn'    => '{staff_id}@mbas.gov.my', // {staff_id} is replaced by the ID typed at sign-in
        ],
        'api' => [
            // REST API MBAS v1.5.1 (rest.mbas.gov.my), MySTAFF > Verify:
            //   POST {url}/api/mystaff/verify  {"username": "12345", "password": "...", "source": "auto"}
            //   -> 200 {"verified": true|false, "source": "epbt"|"ad", "staff": {staff_number, name, email, phone,
            //           department, division ...}}   401 bad token   422 missing field   429 throttled   503 no source
            //   GET  {url}/api/mystaff/status  -> which sources (ePBT, Active Directory) can answer right now
            // Both endpoints need a bearer token issued to eTiket by Bahagian Teknologi Maklumat ('token');
            // alternatively a service account that eTiket logs in with ('service_email' / 'service_password').
            'url'              => 'https://rest.mbas.gov.my',
            'token'            => '',                          // preferred: the API token issued to eTiket
            'service_email'    => '',                          // otherwise: eTiket's own account on the REST API
            'service_password' => '',
            'login_path'       => '/api/v1/login',
            'verify_path'      => '/api/mystaff/verify',
            'status_path'      => '/api/mystaff/status',
            'source'           => 'auto',                      // auto = ePBT first, then Active Directory; or 'epbt' / 'ad'
            'username_field'   => 'username',                  // the field name MySTAFF expects for the staff username
            'send'             => 'staff_id',                  // what eTiket sends as that username: 'staff_id' or 'email'
            // First sign-in creates the eTiket account from the staff profile MySTAFF returns (name, e-mail,
            // phone, department). The department is matched by name; if nothing matches, this one is used.
            'auto_create'           => true,
            'default_department_id' => null,
            // Names ePBT spells differently from the organisation chart: 'NAME FROM MYSTAFF' => eTiket
            // department name or full ticket code. Check Rekod aktiviti for lines starting "MySTAFF:" to see
            // what the API sends for people who landed in the wrong place.
            'department_map' => [
                // Abbreviations used by the HR user list (SenaraiPengguna, Oct 2026) that the tolerant matcher cannot read.
                'BHG KAW.PENYAKIT&PRO.KESIHATAN' => 'Bahagian Kawalan Penyakit, Promosi Kesihatan dan Inspektorat',
                'BHG INSPEKTORAT KES&PSEKITARAN' => 'Bahagian Kawalan Penyakit, Promosi Kesihatan dan Inspektorat',
                'BHG ARKITEK &KAWALAN BNGNAN'    => 'Bahagian Arkitek dan Kawalan Bangunan',
                'BHG BNGUNAN BARU&PENGUATKUASAA' => 'Bahagian Bangunan Baru dan Penguatkuasaan',
                'BHG BEKALAN KONTRAK'            => 'Bahagian Bekalan dan Kontrak',
                'BHG ONE STOP CENTRE'            => 'Bahagian Pusat Setempat (OSC)',
                'BHG PLANCONGAN&KEBUDAYAAN'      => 'Bahagian Pelancongan dan Kebudayaan',
                'BHG KUALITI&KOMUNIKASI K/PORAT' => 'Bahagian Kualiti dan Komunikasi Korporat',
                'BHG UTC'                        => 'Bahagian UTC Kedah',
                'UNIT PERSURUHJAYA BGN (COB)'    => 'Unit Pesuruhjaya Bangunan (COB)',
                'UNIT PEN JAB PEM MYRAKAT'       => 'Unit Pentadbiran (Pembangunan Kemasyarakatan)',
                'UNIT PENTADBIRAN KESIHATAN'     => 'Unit Pentadbiran (Kesihatan Persekitaran)',
                'UNIT PENTADBIRAN KORPORAT'      => 'Unit Pentadbiran (Perancangan Korporat)',
                'UNIT PENTADBIRAN JKP'           => 'Unit Pentadbiran (Khidmat Pengurusan)',
                'UNIT PENTAD.KAWALAN BANGUNAN'   => 'Unit Pentadbiran (Kawalan Bangunan)',
                'UNIT PENTADBIRAN PERANCANG'     => 'Unit Pentadbiran (Perancangan Pembangunan)',
                'UNIT PENTADBIRAN PENILAIAN'     => 'Unit Pentadbiran (Penilaian)',
                'UNIT PENTADBIRAN KEWANGAN'      => 'Unit Pentadbiran (Kewangan)',
                'UNIT PENTADBIRAN KEJURUTERAAN'  => 'Unit Pentadbiran (Kejuruteraan)',
                'UNIT OSC KEJURUTERAAN'          => 'Jabatan Kejuruteraan',
                'AHLI MAJLIS'                    => 'Pejabat Datuk Bandar',
                'PEJABAT DATUK BANDAR'           => 'Pejabat Datuk Bandar',
            ],
            // CA bundle used to verify the API's certificate. rest.mbas.gov.my sends only its own
            // certificate, not the GeoTrust intermediate, so this bundle adds it; set to '' to use PHP's default.
            'ca_file' => __DIR__ . '/certs/ca-bundle.pem',
        ],
    ],

    'app' => [
        'name'     => 'eTiket',
        'timezone' => 'Asia/Kuala_Lumpur',

        // Leave empty to auto-detect from the document root. Set explicitly
        // (e.g. '/eticket') if the auto-detection gets it wrong.
        'base_path' => '',

        // Shows the "demo accounts" strip above the login form. Turn this off
        // once you have replaced the seeded accounts.
        'show_demo_note' => false,

        // Uploads. A screenshot is an image; "attach a file" is for anything heavier.
        'upload_dir'       => __DIR__ . '/../uploads',
        'max_upload_bytes' => 5 * 1024 * 1024,
        'allowed_mimes'    => ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'],
        'max_attachment_bytes'     => 20 * 1024 * 1024,
        'allowed_attachment_mimes' => [
            'application/pdf' => 'pdf',
            'application/msword' => 'doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            'application/vnd.ms-excel' => 'xls',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
            'text/csv' => 'csv', 'text/plain' => 'txt',
            'application/zip' => 'zip', 'video/mp4' => 'mp4',
            'image/png' => 'png', 'image/jpeg' => 'jpg',
        ],

        // Set to true to show PHP errors on screen while developing.
        'debug' => false,
    ],

    /**
     * E-mail delivery. Every notification is also e-mailed to its recipient,
     * and the notification templates in System settings are used for ticket
     * received / resolved, new account and password reset messages.
     *
     * The defaults point at Laragon's Mailpit (Menu > Mailpit), which catches
     * every message locally so you can read them at http://localhost:8025
     * without a real mail server. For the council SMTP server set host, port,
     * username, password and encryption ('tls' for port 587, 'ssl' for 465).
     * app_url is used for links inside e-mails; leave empty to use the
     * address of the request that queued the message.
     */
    'mail' => [
        'enabled'    => true,
        'host'       => '127.0.0.1',
        'port'       => 1025,
        'username'   => '',
        'password'   => '',
        'encryption' => '',            // '', 'tls' or 'ssl'
        'from_email' => 'eticket@mbas.gov.my',
        'from_name'  => 'eTiket',
        'app_url'    => '',            // e.g. 'http://eticket.test'
    ],

];
