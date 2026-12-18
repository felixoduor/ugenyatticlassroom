Options -Indexes
DirectoryIndex index.php

# Block sensitive files
<FilesMatch "\.(sql|md|log|ini)$">
    Order allow,deny
    Deny from all
</FilesMatch>

# Protect config
<Files "config.php">
    Order allow,deny
    Deny from all
</Files>

# Pretty error pages (optional)
ErrorDocument 404 /index.php

# PHP settings
<IfModule mod_php.c>
    php_value upload_max_filesize 20M
    php_value post_max_size 22M
    php_value max_execution_time 120
</IfModule>

# Security headers
<IfModule mod_headers.c>
    Header set X-Content-Type-Options "nosniff"
    Header set X-Frame-Options "SAMEORIGIN"
    Header set X-XSS-Protection "1; mode=block"
    Header set Referrer-Policy "strict-origin-when-cross-origin"
</IfModule>