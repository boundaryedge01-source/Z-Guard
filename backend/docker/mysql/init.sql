-- Akun aplikasi boleh membuat/menghapus database tenant (prefix tenant_).
GRANT ALL PRIVILEGES ON `tenant\_%`.* TO 'zguard'@'%';
FLUSH PRIVILEGES;
