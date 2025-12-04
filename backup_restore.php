<?php
// File: backup_restore.php
// نسخهٔ کامل، امن و توسعه‌یافته برای بازگردانی بکاپ SQL
// - پردازش امن SQL (پشتیبانی از INSERT چندخطی)
// - شمارش دقیق رکوردها
// - mapping خودکار و دستی ستون‌ها
// - حذف خودکار PK از INSERTها برای جلوگیری از Duplicate
// - مدیریت UNIQUE indexes و جلوگیری از خطاهای Duplicate
// - حالت append یا truncate+insert
// - گزارش دقیق و ذخیره در session

ob_start();
session_start();
require 'db_connect.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit;
}

$success_message = '';
$error_message = '';
$debug_log = [];

/* ---------- Helpers: FK checks ---------- */
function disable_foreign_key_checks($conn) {
    @$conn->query("SET FOREIGN_KEY_CHECKS = 0");
}
function enable_foreign_key_checks($conn) {
    @$conn->query("SET FOREIGN_KEY_CHECKS = 1");
}

/* ---------- Helper: get system tables ---------- */
if (!function_exists('get_system_tables')) {
    function get_system_tables($conn) {
        $tables = [];
        $res = $conn->query("SHOW TABLES");
        if ($res) {
            while ($row = $res->fetch_array()) {
                $tables[] = $row[0];
            }
            $res->free();
        }
        return $tables;
    }
}

/* ---------- Read file safely ---------- */
function read_file_content($file_path) {
    if (!file_exists($file_path)) return ['error' => 'فایل یافت نشد'];
    $content = file_get_contents($file_path);
    if ($content === false) return ['error' => 'خطا در خواندن فایل'];
    $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
    return ['content' => $content];
}

/* ---------- Strip comments ---------- */
function strip_sql_comments($sql) {
    $sql = preg_replace('/\/\*.*?\*\//s', ' ', $sql);
    $sql = preg_replace('/--.*(\r?\n)/', "\n", $sql);
    $sql = preg_replace('/#.*(\r?\n)/', "\n", $sql);
    return $sql;
}

/* ---------- Split statements (parser امن) ---------- */
function split_sql_statements($sql) {
    $statements = [];
    $len = strlen($sql);
    $current = '';
    $in_string = false;
    $string_char = '';
    $escape = false;
    $i = 0;

    while ($i < $len) {
        $ch = $sql[$i];
        $current .= $ch;

        if ($in_string) {
            if ($escape) {
                $escape = false;
            } else {
                if ($ch === '\\') {
                    $escape = true;
                } elseif ($ch === $string_char) {
                    $in_string = false;
                    $string_char = '';
                }
            }
        } else {
            if ($ch === "'" || $ch === '"') {
                $in_string = true;
                $string_char = $ch;
            } elseif ($ch === ';') {
                $stmt = trim($current);
                if ($stmt !== '') $statements[] = $stmt;
                $current = '';
            }
        }
        $i++;
    }

    $left = trim($current);
    if ($left !== '') $statements[] = $left;
    return $statements;
}

/* ---------- Count tuples in INSERT VALUES(...) ---------- */
function count_insert_values_tuples($insert_sql) {
    if (!is_string($insert_sql)) return 1;
    if (!preg_match('/\bVALUES\b/i', $insert_sql, $m, PREG_OFFSET_CAPTURE)) {
        return 1;
    }
    $pos = $m[0][1];
    $len = strlen($insert_sql);
    $i = $pos + strlen($m[0][0]);
    while ($i < $len && ctype_space($insert_sql[$i])) $i++;
    $in_string = false;
    $string_char = '';
    $escape = false;
    $depth = 0;
    $tuple_count = 0;
    for ($j = $i; $j < $len; $j++) {
        $ch = $insert_sql[$j];
        if ($in_string) {
            if ($escape) $escape = false;
            else {
                if ($ch === '\\') $escape = true;
                elseif ($ch === $string_char) { $in_string = false; $string_char = ''; }
            }
        } else {
            if ($ch === "'" || $ch === '"') { $in_string = true; $string_char = $ch; }
            elseif ($ch === '(') {
                if ($depth === 0) $tuple_count++;
                $depth++;
            } elseif ($ch === ')') {
                if ($depth > 0) $depth--;
            } elseif ($ch === ';') {
                break;
            }
        }
    }
    return max(1, $tuple_count);
}

/* ---------- Parse INSERT header (table + optional columns) ---------- */
function parse_insert_header($sql) {
    $res = ['table' => null, 'columns' => null];
    if (!is_string($sql)) return $res;
    if (preg_match('/^\s*(INSERT|REPLACE)\s+(?:INTO\s+)?`?([a-zA-Z0-9_]+)`?/i', $sql, $m)) {
        $res['table'] = $m[2];
    } elseif (preg_match('/INTO\s+`?([a-zA-Z0-9_]+)`?/i', $sql, $m2)) {
        $res['table'] = $m2[1];
    }
    if (preg_match('/INTO\s+`?[a-zA-Z0-9_]+`?\s*\((.*?)\)\s*VALUES/iis', $sql, $mc)) {
        $cols_raw = $mc[1];
        $cols = preg_split('/\s*,\s*/', trim($cols_raw));
        $cols = array_map(function($c){ return trim(trim($c), "` \t\n\r\0\x0B"); }, $cols);
        $res['columns'] = $cols;
    }
    return $res;
}

/* ---------- Extract VALUES tuples as raw strings (keeps parentheses) ---------- */
function extract_values_tuples_raw($insert_sql) {
    $tuples = [];
    if (!is_string($insert_sql)) return $tuples;
    if (!preg_match('/\bVALUES\b/i', $insert_sql, $m, PREG_OFFSET_CAPTURE)) {
        return $tuples;
    }
    $pos = $m[0][1] + strlen($m[0][0]);
    $substr = substr($insert_sql, $pos);
    $current = '';
    $in_string = false;
    $string_char = '';
    $escape = false;
    $depth = 0;
    $started = false;
    $len = strlen($substr);
    for ($i = 0; $i < $len; $i++) {
        $ch = $substr[$i];
        if ($in_string) {
            $current .= $ch;
            if ($escape) $escape = false;
            else {
                if ($ch === '\\') $escape = true;
                elseif ($ch === $string_char) { $in_string = false; $string_char = ''; }
            }
        } else {
            if ($ch === "'" || $ch === '"') {
                $in_string = true; $string_char = $ch; $current .= $ch;
            } elseif ($ch === '(') {
                $depth++; $started = true; $current .= $ch;
            } elseif ($ch === ')') {
                $depth--; $current .= $ch;
                if ($depth === 0 && $started) {
                    $tuples[] = trim($current);
                    $current = '';
                    $started = false;
                }
            } elseif ($ch === ';') {
                break;
            } else {
                if ($started) $current .= $ch;
            }
        }
    }
    return $tuples;
}

/* ---------- Execute statement safely ---------- */
function execute_statement($conn, $sql) {
    $result = ['ok' => false, 'error' => null, 'affected_rows' => 0];

    if (!is_string($sql)) {
        $result['error'] = 'Empty or invalid SQL (not a string)';
        return $result;
    }

    $trimmed = trim($sql);
    if ($trimmed === '' || $trimmed === ';') {
        $result['ok'] = true;
        $result['affected_rows'] = 0;
        return $result;
    }

    while (substr($trimmed, -1) === ';') {
        $trimmed = rtrim(substr($trimmed, 0, -1));
    }

    if ($trimmed === '') {
        $result['ok'] = true;
        return $result;
    }

    if ($conn->query($trimmed) === TRUE) {
        $result['ok'] = true;
        $result['affected_rows'] = $conn->affected_rows;
    } else {
        $result['error'] = $conn->error;
    }
    return $result;
}

/* ---------- Get target table columns (ordered) ---------- */
function get_table_columns($conn, $table) {
    $cols = [];
    $res = $conn->query("SHOW COLUMNS FROM `" . $conn->real_escape_string($table) . "`");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $cols[] = $row['Field'];
        }
        $res->free();
    }
    return $cols;
}

/* ---------- Get primary key column name for a table ---------- */
function get_primary_key_column($conn, $table) {
    $res = $conn->query("SHOW KEYS FROM `".$conn->real_escape_string($table)."` WHERE Key_name = 'PRIMARY'");
    if ($res) {
        $row = $res->fetch_assoc();
        $res->free();
        return $row['Column_name'] ?? null;
    }
    return null;
}

/* ---------- Get unique indexes for a table ---------- */
function get_unique_indexes($conn, $table) {
    $uniques = [];
    $res = $conn->query("SHOW INDEX FROM `".$conn->real_escape_string($table)."` WHERE Non_unique = 0");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $key = $row['Key_name'];
            $uniques[$key][] = $row['Column_name'];
        }
        $res->free();
    }
    return $uniques;
}

/* ---------- Normalize string values (trim, remove zero-width, NFC) ---------- */
function normalize_value($v) {
    if (!is_string($v)) return $v;
    $v = preg_replace('/[\x{200B}-\x{200F}\x{FEFF}\p{C}]+/u', '', $v);
    $v = trim($v);
    if (function_exists('normalizer_normalize')) {
        $v = normalizer_normalize($v, Normalizer::FORM_C);
    }
    return $v;
}

/* ---------- Default manual mapping (قابل ویرایش) ---------- */
$column_mapping = [
    // مثال:
    // 'lessons' => ['old_col_name' => 'new_col_name'],
];

/* ---------- Apply manual mapping when INSERT has explicit columns ---------- */
function apply_manual_mapping($sql, $mapping_for_table) {
    if (empty($mapping_for_table) || !is_string($sql)) return $sql;
    if (!preg_match('/INTO\s+`?[a-zA-Z0-9_]+`?\s*\((.*?)\)\s*VALUES/iis', $sql, $m)) return $sql;
    $cols_raw = $m[1];
    $cols = preg_split('/\s*,\s*/', trim($cols_raw));
    $cols = array_map(function($c){ return trim(trim($c), "` \t\n\r\0\x0B"); }, $cols);
    $new_cols = [];
    foreach ($cols as $c) {
        if (isset($mapping_for_table[$c])) $new_cols[] = "`" . $mapping_for_table[$c] . "`";
        else $new_cols[] = "`" . $c . "`";
    }
    $new_cols_str = '(' . implode(', ', $new_cols) . ')';
    $sql = preg_replace('/(INTO\s+`?[a-zA-Z0-9_]+`?)\s*\(.*?\)\s*(VALUES)/is', '$1 ' . $new_cols_str . ' $2', $sql, 1);
    return $sql;
}

/* ---------- Build automatic mapping between source columns and target columns ---------- */
function build_auto_mapping($source_cols, $target_cols) {
    $result = ['columns' => [], 'defaults' => []];
    if (!empty($source_cols) && is_array($source_cols)) {
        foreach ($source_cols as $s) {
            if (in_array($s, $target_cols)) {
                $result['columns'][] = $s;
            } else {
                $found = null;
                foreach ($target_cols as $t) {
                    if (mb_strtolower($t) === mb_strtolower($s)) { $found = $t; break; }
                }
                if ($found) $result['columns'][] = $found;
                else $result['columns'][] = $s;
            }
        }
    } else {
        $result['columns'] = $target_cols;
    }
    return $result;
}

/* ---------- Transform INSERT for target table ---------- */
function transform_insert_for_target($conn, $insert_sql, $table_name, $manual_map = []) {
    if (!is_string($insert_sql)) return $insert_sql;
    $target_cols = get_table_columns($conn, $table_name);
    if (empty($target_cols)) return $insert_sql;

    if (!empty($manual_map)) {
        $mapped = apply_manual_mapping($insert_sql, $manual_map);
        return $mapped;
    }

    $parsed = parse_insert_header($insert_sql);
    $source_cols = $parsed['columns'] ?? null;

    if (!empty($source_cols)) {
        $auto = build_auto_mapping($source_cols, $target_cols);
        $mapped_cols = $auto['columns'];
        $new_cols = array_map(function($c){ return "`" . $c . "`"; }, $mapped_cols);
        $new_cols_str = '(' . implode(', ', $new_cols) . ')';
        $insert_sql = preg_replace('/(INTO\s+`?[a-zA-Z0-9_]+`?)\s*\(.*?\)\s*(VALUES)/is', '$1 ' . $new_cols_str . ' $2', $insert_sql, 1);
        return $insert_sql;
    } else {
        $tuples = extract_values_tuples_raw($insert_sql);
        if (empty($tuples)) return $insert_sql;
        $first = $tuples[0];
        $inner = trim($first);
        if (strlen($inner) > 0 && $inner[0] === '(') $inner = substr($inner,1, -1);
        $in_string = false; $string_char = ''; $escape = false; $depth = 0; $commas = 0;
        for ($i=0;$i<strlen($inner);$i++){
            $ch = $inner[$i];
            if ($in_string) {
                if ($escape) $escape=false;
                else {
                    if ($ch === '\\') $escape=true;
                    elseif ($ch === $string_char) { $in_string=false; $string_char=''; }
                }
            } else {
                if ($ch === "'" || $ch === '"') { $in_string=true; $string_char=$ch; }
                elseif ($ch === '(') $depth++;
                elseif ($ch === ')') $depth--;
                elseif ($ch === ',' && $depth === 0) $commas++;
            }
        }
        $arity = $commas + 1;
        if ($arity > count($target_cols)) {
            return $insert_sql;
        }
        $use_cols = array_slice($target_cols, 0, $arity);
        $new_cols = array_map(function($c){ return "`".$c."`"; }, $use_cols);
        $new_cols_str = '(' . implode(', ', $new_cols) . ')';
        $pattern = '/(INSERT\s+(?:IGNORE\s+)?(?:INTO\s+)?`?'.preg_quote($table_name,'/').'`?)\s*VALUES/i';
        $insert_sql = preg_replace($pattern, '$1 ' . $new_cols_str . ' VALUES', $insert_sql, 1);
        return $insert_sql;
    }
}

/* ---------- Remove primary key column from INSERT ---------- */
function remove_primary_key_from_insert($conn, $insert_sql, $table) {
    if (!is_string($insert_sql) || trim($insert_sql) === '') return $insert_sql;

    $pk = get_primary_key_column($conn, $table);
    if (!$pk) return $insert_sql;

    // Only handle INSERTs that include explicit column list
    if (!preg_match('/INTO\s+`?'.preg_quote($table,'/').'`?\s*\((.*?)\)\s*VALUES\s*(.*)$/is', $insert_sql, $m)) {
        return $insert_sql;
    }

    $cols_raw = $m[1];
    $cols = preg_split('/\s*,\s*/', trim($cols_raw));
    $cols = array_map(function($c){ return trim($c, " `\t\n\r\0\x0B"); }, $cols);

    $pk_indexes = [];
    foreach ($cols as $i => $c) {
        if (strcasecmp($c, $pk) === 0) $pk_indexes[] = $i;
    }
    if (empty($pk_indexes)) return $insert_sql;

    $tuples = extract_values_tuples_raw($insert_sql);
    if (empty($tuples)) return $insert_sql;

    $new_tuples = [];
    foreach ($tuples as $t) {
        $inner = trim($t);
        if (strlen($inner) > 0 && $inner[0] === '(') $inner = substr($inner,1, -1);

        $values = [];
        $len = strlen($inner);
        $cur = ''; $in_str=false; $esc=false; $depth=0;
        for ($i=0;$i<$len;$i++){
            $ch = $inner[$i];
            if ($in_str) {
                $cur .= $ch;
                if ($esc) $esc=false;
                else {
                    if ($ch === '\\') $esc=true;
                    elseif ($ch === $in_str) $in_str=false;
                }
            } else {
                if ($ch === "'" || $ch === '"') { $in_str = $ch; $cur .= $ch; }
                elseif ($ch === '(') { $depth++; $cur .= $ch; }
                elseif ($ch === ')') { $depth--; $cur .= $ch; }
                elseif ($ch === ',' && $depth === 0) { $values[] = trim($cur); $cur=''; }
                else { $cur .= $ch; }
            }
        }
        if (strlen(trim($cur))>0) $values[] = trim($cur);

        $new_vals = [];
        foreach ($values as $idx => $v) {
            if (!in_array($idx, $pk_indexes)) $new_vals[] = $v;
        }
        $new_tuples[] = '(' . implode(', ', $new_vals) . ')';
    }

    $use_cols = [];
    foreach ($cols as $i => $c) {
        if (!in_array($i, $pk_indexes)) $use_cols[] = "`".$c."`";
    }
    $new_cols_str = '(' . implode(', ', $use_cols) . ')';

    if (preg_match('/^(INSERT\s+(?:IGNORE\s+)?(?:INTO\s+`?'.preg_quote($table,'/').'`?))/i', $insert_sql, $p)) {
        $into_part = $p[1];
    } else {
        $into_part = "INSERT INTO `".$table."`";
    }

    $new_sql = $into_part . ' ' . $new_cols_str . ' VALUES ' . implode(', ', $new_tuples) . ';';
    return $new_sql;
}

/* ---------- Safe truncate ---------- */
function safe_truncate_table($conn, $table) {
    try {
        $check = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
        if (!$check || $check->num_rows == 0) return false;
        disable_foreign_key_checks($conn);
        $conn->query("TRUNCATE TABLE `$table`");
        enable_foreign_key_checks($conn);
        return true;
    } catch (Exception $e) {
        enable_foreign_key_checks($conn);
        return false;
    }
}

/* ---------- Safe insert with unique handling ---------- */
function safe_insert_with_unique_handling($conn, $insert_sql, $table) {
    $uniques = get_unique_indexes($conn, $table);
    if (empty($uniques)) {
        return execute_statement($conn, $insert_sql);
    }

    if (preg_match('/INTO\s+`?'.preg_quote($table,'/').'`?\s*\((.*?)\)\s*VALUES\s*(.*)$/is', $insert_sql, $m)) {
        $cols_raw = $m[1];
        $cols = preg_split('/\s*,\s*/', trim($cols_raw));
        $cols = array_map(function($c){ return trim($c, " `\t\n\r\0\x0B"); }, $cols);
        $tuples = extract_values_tuples_raw($insert_sql);
        $ok_count = 0;
        $errors = [];
        foreach ($tuples as $t) {
            $inner = trim($t);
            if ($inner[0] === '(') $inner = substr($inner,1,-1);
            $values = []; $len = strlen($inner); $cur=''; $in_str=false; $esc=false; $depth=0;
            for ($i=0;$i<$len;$i++){
                $ch = $inner[$i];
                if ($in_str) {
                    $cur .= $ch;
                    if ($esc) $esc=false;
                    else {
                        if ($ch === '\\') $esc=true;
                        elseif ($ch === $in_str) $in_str=false;
                    }
                } else {
                    if ($ch === "'" || $ch === '"') { $in_str=$ch; $cur .= $ch; }
                    elseif ($ch === '(') { $depth++; $cur .= $ch; }
                    elseif ($ch === ')') { $depth--; $cur .= $ch; }
                    elseif ($ch === ',' && $depth === 0) { $values[] = trim($cur); $cur=''; }
                    else { $cur .= $ch; }
                }
            }
            if (strlen(trim($cur))>0) $values[] = trim($cur);

            $rowAssoc = [];
            foreach ($cols as $idx => $colName) {
                $rowAssoc[$colName] = $values[$idx] ?? 'NULL';
            }

            $conflict = false;
            foreach ($uniques as $key => $uniqueCols) {
                $whereParts = [];
                foreach ($uniqueCols as $uc) {
                    $val = $rowAssoc[$uc] ?? null;
                    if (is_string($val) && preg_match("/^'(.*)'$/s", $val, $mm)) {
                        $val = normalize_value(stripslashes($mm[1]));
                        $whereParts[] = "`$uc` = '".$conn->real_escape_string($val)."'";
                    } else {
                        $whereParts[] = "`$uc` = $val";
                    }
                }
                $where = implode(' AND ', $whereParts);
                $checkSql = "SELECT 1 FROM `".$conn->real_escape_string($table)."` WHERE $where LIMIT 1";
                $r = $conn->query($checkSql);
                if ($r && $r->num_rows > 0) {
                    $conflict = true;
                    break;
                }
            }

            if ($conflict) {
                $_SESSION['restore_report']['duplicates'][] = "Conflict on $table for values: " . json_encode($rowAssoc, JSON_UNESCAPED_UNICODE);
                continue;
            } else {
                $singleSql = "INSERT INTO `".$conn->real_escape_string($table)."` (" . implode(', ', array_map(function($c){ return "`$c`"; }, $cols)) . ") VALUES " . $t . ";";
                $res = execute_statement($conn, $singleSql);
                if ($res['ok']) $ok_count += ($res['affected_rows'] > 0 ? $res['affected_rows'] : 1);
                else $errors[] = $res['error'];
            }
        }
        return ['ok' => (empty($errors)), 'error' => (empty($errors) ? null : implode('; ', $errors)), 'affected_rows' => $ok_count];
    } else {
        $ignoreSql = preg_replace('/^\s*INSERT\s+/i', 'INSERT IGNORE ', $insert_sql, 1);
        return execute_statement($conn, $ignoreSql);
    }
}

/* ---------- Process uploaded file (upload & parse) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['backup_file']) && $_FILES['backup_file']['error'] === 0) {
    $upload_dir = 'backups/';
    if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);

    $file_name = $_FILES['backup_file']['name'];
    $file_tmp = $_FILES['backup_file']['tmp_name'];
    $file_size = $_FILES['backup_file']['size'];
    $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
    $allowed_extensions = ['sql', 'txt', 'bak'];

    if (!in_array($file_ext, $allowed_extensions)) {
        $error_message = 'فایل باید با پسوند .sql, .txt یا .bak باشد.';
    } elseif ($file_size > 300 * 1024 * 1024) {
        $error_message = 'حجم فایل نباید بیشتر از 300 مگابایت باشد.';
    } else {
        $new_file_name = 'restore_' . date('Y-m-d_H-i-s') . '.' . $file_ext;
        $file_path = $upload_dir . $new_file_name;
        if (move_uploaded_file($file_tmp, $file_path)) {
            $read = read_file_content($file_path);
            if (isset($read['error'])) {
                $error_message = 'خطا در خواندن فایل: ' . $read['error'];
                @unlink($file_path);
            } else {
                $content = $read['content'];
                $content = strip_sql_comments($content);
                $statements = split_sql_statements($content);

                $tables_data = [];
                foreach ($statements as $stmt) {
                    $stmt_trim = trim($stmt);
                    if ($stmt_trim === '' || $stmt_trim === ';') continue;

                    if (preg_match('/^\s*CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([a-zA-Z0-9_]+)`?/i', $stmt_trim, $m)) {
                        $t = $m[1];
                        $tables_data[$t]['structure'] = $stmt_trim;
                        $tables_data[$t]['type'] = 'structure';
                    } elseif (preg_match('/^\s*DROP\s+TABLE\s+(?:IF\s+EXISTS\s+)?`?([a-zA-Z0-9_]+)`?/i', $stmt_trim, $m)) {
                        $t = $m[1];
                        $tables_data[$t]['drop'] = $stmt_trim;
                        $tables_data[$t]['type'] = 'drop';
                    } elseif (preg_match('/^\s*ALTER\s+TABLE\s+`?([a-zA-Z0-9_]+)`?/i', $stmt_trim, $m)) {
                        $t = $m[1];
                        $tables_data[$t]['alter'][] = $stmt_trim;
                    } elseif (preg_match('/^\s*(INSERT|REPLACE)\b/i', $stmt_trim)) {
                        if (preg_match('/^\s*(INSERT|REPLACE)\s+(?:INTO\s+)?`?([a-zA-Z0-9_]+)`?/i', $stmt_trim, $m2)) {
                            $t = $m2[2];
                        } else {
                            if (preg_match('/INTO\s+`?([a-zA-Z0-9_]+)`?/i', $stmt_trim, $m3)) $t = $m3[1];
                            else $t = 'unknown';
                        }
                        if (!isset($tables_data[$t]['data'])) $tables_data[$t]['data'] = [];
                        $tuples = count_insert_values_tuples($stmt_trim);
                        $tables_data[$t]['data'][] = ['sql' => $stmt_trim, 'tuples' => $tuples];
                        $tables_data[$t]['type'] = 'data';
                        $tables_data[$t]['record_count'] = isset($tables_data[$t]['record_count']) ? $tables_data[$t]['record_count'] + $tuples : $tuples;
                    } else {
                        $tables_data['__other__'][] = $stmt_trim;
                    }
                }

                if (empty($tables_data)) {
                    $error_message = 'هیچ statement قابل پردازشی در فایل یافت نشد.';
                    @unlink($file_path);
                } else {
                    $_SESSION['restore_data'] = $tables_data;
                    $_SESSION['restore_file'] = $file_path;
                    $success_message = 'فایل با موفقیت آپلود و تحلیل شد. ' . (count($tables_data) - (isset($tables_data['__other__'])?1:0)) . ' جدول/بخش شناسایی شد.';
                }
            }
        } else {
            $error_message = 'خطا در آپلود فایل. لطفاً مجدداً تلاش کنید.';
        }
    }
}

/* ---------- Perform restore ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['restore_tables'])) {
    if (!validate_csrf_token($_POST['csrf_token'])) die("CSRF invalid");

    if (!isset($_SESSION['restore_data']) || empty($_SESSION['restore_data'])) {
        $error_message = 'داده‌ای برای بازگردانی وجود ندارد.';
    } else {
        $tables_to_restore = $_POST['tables'] ?? [];
        $restore_method = $_POST['restore_method'] ?? 'append';
        $conn = get_db_connection();
        $system_tables = get_system_tables($conn);

        $summary = ['tables' => [], 'total_records' => 0, 'successful_records' => 0, 'errors' => [], 'duplicates' => []];
        // initialize report in session
        $_SESSION['restore_report'] = ['tables' => [], 'total_records' => 0, 'successful_records' => 0, 'errors' => [], 'duplicates' => []];

        disable_foreign_key_checks($conn);

        if (isset($_SESSION['restore_data']['__other__'])) {
            foreach ($_SESSION['restore_data']['__other__'] as $other_stmt) {
                $exec = execute_statement($conn, $other_stmt);
                if (!$exec['ok']) {
                    $summary['errors'][] = "Other statement failed: " . $exec['error'];
                    $_SESSION['restore_report']['errors'][] = "Other statement failed: " . $exec['error'];
                }
            }
        }

        try {
            foreach ($_SESSION['restore_data'] as $table_name => $table_data) {
                if ($table_name === '__other__') continue;
                if (!isset($tables_to_restore[$table_name]) || $tables_to_restore[$table_name] !== 'restore') continue;

                $table_result = ['table' => $table_name, 'records_processed' => $table_data['record_count'] ?? 0, 'records_successful' => 0, 'errors' => []];
                $summary['total_records'] += $table_result['records_processed'];

                $table_exists = in_array($table_name, $system_tables);
                if (!$table_exists && isset($table_data['structure'])) {
                    $create_exec = execute_statement($conn, $table_data['structure']);
                    if (!$create_exec['ok']) {
                        $table_result['errors'][] = "خطا در ایجاد جدول $table_name: " . $create_exec['error'];
                        $summary['errors'][] = "Create table $table_name failed: " . $create_exec['error'];
                        $_SESSION['restore_report']['errors'][] = "Create table $table_name failed: " . $create_exec['error'];
                        $summary['tables'][] = $table_result;
                        continue;
                    } else {
                        $table_exists = true;
                        $system_tables[] = $table_name;
                    }
                }

                if ($restore_method === 'truncate' && $table_exists) {
                    if (!safe_truncate_table($conn, $table_name)) {
                        $table_result['errors'][] = "خطا در خالی کردن جدول $table_name";
                        $_SESSION['restore_report']['errors'][] = "خطا در خالی کردن جدول $table_name";
                    }
                }

                if (isset($table_data['data']) && is_array($table_data['data'])) {
                    $conn->begin_transaction();
                    $table_success = 0;

                    foreach ($table_data['data'] as $insert_item) {
                        $insert_sql = is_array($insert_item) ? ($insert_item['sql'] ?? '') : $insert_item;
                        if ($insert_sql === '') continue;

                        $manual_map = $column_mapping[$table_name] ?? [];
                        $transformed = transform_insert_for_target($conn, $insert_sql, $table_name, $manual_map);

                        // اگر جدول موجود است و رکورد دارد، تلاش کن PK را حذف کنی تا از Duplicate جلوگیری شود
                        if ($table_exists) {
                            $resCount = $conn->query("SELECT 1 FROM `".$conn->real_escape_string($table_name)."` LIMIT 1");
                            $hasRows = ($resCount && $resCount->num_rows > 0);
                            if ($hasRows) {
                                $attempt = remove_primary_key_from_insert($conn, $transformed, $table_name);
                                if (is_string($attempt) && $attempt !== $transformed) {
                                    $transformed = $attempt;
                                } else {
                                    if (!preg_match('/INTO\s+`?'.preg_quote($table_name,'/').'`?\s*\(.*?\)\s*VALUES/i', $transformed)) {
                                        $transformed = preg_replace('/^\s*INSERT\s+/i', 'INSERT IGNORE ', $transformed, 1);
                                    }
                                }
                            }
                        }

                        // Use safe insert with unique handling for INSERT statements
                        if (preg_match('/^\s*(INSERT|REPLACE)\b/i', $transformed)) {
                            $safeExec = safe_insert_with_unique_handling($conn, $transformed, $table_name);
                            if (is_array($safeExec)) {
                                if ($safeExec['ok']) {
                                    $affected = $safeExec['affected_rows'] ?? ($insert_item['tuples'] ?? 1);
                                    $table_success += $affected;
                                } else {
                                    $table_result['errors'][] = "خطا در اجرای INSERT برای $table_name: " . ($safeExec['error'] ?? 'unknown');
                                    $summary['errors'][] = "Insert error on $table_name: " . ($safeExec['error'] ?? 'unknown');
                                    $_SESSION['restore_report']['errors'][] = "Insert error on $table_name: " . ($safeExec['error'] ?? 'unknown');
                                }
                            } else {
                                // fallback to execute_statement
                                $exec = execute_statement($conn, $transformed);
                                if ($exec['ok']) {
                                    $affected = $exec['affected_rows'] > 0 ? $exec['affected_rows'] : ($insert_item['tuples'] ?? 1);
                                    $table_success += $affected;
                                } else {
                                    if (stripos($exec['error'], 'Duplicate entry') !== false) {
                                        $summary['duplicates'][] = "Duplicate on table $table_name: " . $exec['error'] . " | SQL: " . (strlen($transformed) > 500 ? substr($transformed,0,500).'...' : $transformed);
                                        $_SESSION['restore_report']['duplicates'][] = end($summary['duplicates']);
                                        $ignore_sql = preg_replace('/^\s*INSERT\s+/i', 'INSERT IGNORE ', $transformed, 1);
                                        $exec2 = execute_statement($conn, $ignore_sql);
                                        if ($exec2['ok']) {
                                            $affected = $exec2['affected_rows'] > 0 ? $exec2['affected_rows'] : ($insert_item['tuples'] ?? 1);
                                            $table_success += $affected;
                                            continue;
                                        }
                                    }
                                    $table_result['errors'][] = "خطا در اجرای INSERT برای $table_name: " . $exec['error'] . " | SQL: " . (strlen($transformed) > 500 ? substr($transformed,0,500).'...' : $transformed);
                                    $summary['errors'][] = "Insert error on $table_name: " . $exec['error'];
                                    $_SESSION['restore_report']['errors'][] = "Insert error on $table_name: " . $exec['error'];
                                }
                            }
                        } else {
                            // Non-insert statements: execute directly
                            $exec = execute_statement($conn, $transformed);
                            if ($exec['ok']) {
                                $affected = $exec['affected_rows'] > 0 ? $exec['affected_rows'] : 0;
                                $table_success += $affected;
                            } else {
                                $table_result['errors'][] = "خطا در اجرای statement برای $table_name: " . $exec['error'];
                                $summary['errors'][] = "Statement error on $table_name: " . $exec['error'];
                                $_SESSION['restore_report']['errors'][] = "Statement error on $table_name: " . $exec['error'];
                            }
                        }
                    }

                    $conn->commit();
                    $table_result['records_successful'] = $table_success;
                    $summary['successful_records'] += $table_success;
                }

                $summary['tables'][] = $table_result;
                $_SESSION['restore_report']['tables'][] = $table_result;
            }

            enable_foreign_key_checks($conn);

            if (isset($_SESSION['restore_file']) && file_exists($_SESSION['restore_file'])) @unlink($_SESSION['restore_file']);
            unset($_SESSION['restore_data']);
            unset($_SESSION['restore_file']);

            $success_message = "بازگردانی انجام شد.<br>";
            $success_message .= "تعداد رکوردهای پردازش شده: " . number_format($summary['total_records']) . "<br>";
            $success_message .= "تعداد رکوردهای موفق: " . number_format($summary['successful_records']) . "<br>";
            $failed = $summary['total_records'] - $summary['successful_records'];
            if ($failed > 0) {
                $success_message .= "تعداد رکوردهای ناموفق: " . number_format($failed) . "<br>";
                $_SESSION['restore_report']['total_records'] = $summary['total_records'];
                $_SESSION['restore_report']['successful_records'] = $summary['successful_records'];
                $_SESSION['restore_report']['errors'] = $summary['errors'];
                $_SESSION['restore_report']['duplicates'] = $summary['duplicates'];
            } else {
                $success_message .= "همه رکوردها با موفقیت منتقل شدند.";
                $_SESSION['restore_report']['total_records'] = $summary['total_records'];
                $_SESSION['restore_report']['successful_records'] = $summary['successful_records'];
            }

            log_activity($_SESSION['admin_id'], "Restored backup", "Tables restored: " . count($summary['tables']) . ", Records: {$summary['successful_records']}/{$summary['total_records']}");

        } catch (Exception $e) {
            enable_foreign_key_checks($conn);
            $error_message = "خطای کلی در پردازش: " . $e->getMessage();
            $_SESSION['restore_report']['errors'][] = $error_message;
        }

        $conn->close();
    }
}

/* ---------- Cleanup old files ---------- */
$backup_dir = 'backups/';
if (is_dir($backup_dir)) {
    $files = glob($backup_dir . 'restore_*');
    $now = time();
    foreach ($files as $file) {
        if (is_file($file) && ($now - filemtime($file) > 3600)) @unlink($file);
    }
}

/* ---------- End of PHP logic. Close PHP block before HTML ---------- */
?>
<!-- HTML / UI (حفظ استایل اصلی) -->
<div class="container-fluid">
    <div class="card shadow-lg border-0">
        <div class="card-header bg-warning text-white py-3">
            <h5 class="mb-0"><i class="bi bi-cloud-arrow-up"></i> سیستم بازگردانی پشتیبان (پیشرفته)</h5>
        </div>
        <div class="card-body p-4">
            <?php if ($success_message): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <i class="bi bi-check-circle-fill me-2"></i>
                    <div><?php echo $success_message; ?></div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if ($error_message): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i>
                    <div><?php echo $error_message; ?></div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- Upload form -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-light py-3">
                    <h6 class="mb-0"><i class="bi bi-upload"></i> آپلود فایل پشتیبان</h6>
                </div>
                <div class="card-body">
                    <form method="post" enctype="multipart/form-data" id="uploadForm">
                        <div class="row g-3">
                            <div class="col-md-8">
                                <label for="backup_file" class="form-label">انتخاب فایل پشتیبان</label>
                                <input type="file" name="backup_file" id="backup_file" class="form-control" accept=".sql,.txt,.bak" required>
                                <div class="form-text">
                                    فرمت‌های مجاز: SQL, TXT, BAK | حداکثر حجم: 300MB
                                    <br>سیستم به‌صورت امن و دقیق فایل را پردازش می‌کند (پشتیبانی از INSERT چندتایی).
                                </div>
                            </div>
                            <div class="col-md-4 d-flex align-items-end">
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="bi bi-cloud-upload"></i> آپلود و تحلیل فایل
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Restore management -->
            <?php if (isset($_SESSION['restore_data']) && !empty($_SESSION['restore_data'])): ?>
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-info text-white py-3">
                        <h6 class="mb-0">
                            <i class="bi bi-table"></i> مدیریت بازگردانی داده‌ها
                            <span class="badge bg-light text-dark ms-2">
                                <?php
                                $total_tables = count(array_filter(array_keys($_SESSION['restore_data']), function($k){ return $k !== '__other__'; }));
                                $total_records = 0;
                                foreach ($_SESSION['restore_data'] as $t => $d) {
                                    if ($t === '__other__') continue;
                                    $total_records += $d['record_count'] ?? 0;
                                }
                                echo $total_tables . ' جدول - ' . number_format($total_records) . ' رکورد';
                                ?>
                            </span>
                        </h6>
                    </div>
                    <div class="card-body">
                        <form method="post" id="restoreForm">
                            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">

                            <div class="alert alert-info mb-4">
                                <h6><i class="bi bi-lightbulb"></i> روش کار</h6>
                                <p class="mb-2">سیستم فایل را به‌صورت امن پارس کرده و INSERTها را اجرا می‌کند. می‌توانید برای هر جدول انتخاب کنید که داده‌ها اضافه شوند یا جدول خالی و سپس درج شود.</p>
                                <small class="text-muted">✅ پشتیبانی از INSERT چندخطی و چندتایی</small><br>
                                <small class="text-muted">✅ حذف خودکار PK برای جلوگیری از Duplicate</small><br>
                                <small class="text-muted">✅ مدیریت UNIQUE indexes و جلوگیری از خطا</small>
                            </div>

                            <div class="table-responsive">
                                <table class="table table-striped table-hover">
                                    <thead class="table-dark">
                                        <tr>
                                            <th><input type="checkbox" id="selectAll" checked></th>
                                            <th>نام جدول</th>
                                            <th>نوع داده</th>
                                            <th>تعداد رکورد</th>
                                            <th>وضعیت در سیستم</th>
                                            <th>نمونه</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $conn = get_db_connection();
                                        $system_tables = get_system_tables($conn);
                                        foreach ($_SESSION['restore_data'] as $table_name => $table_data):
                                            if ($table_name === '__other__') continue;
                                            $table_exists = in_array($table_name, $system_tables);
                                            $record_count = $table_data['record_count'] ?? 0;
                                            $table_type = $table_data['type'] ?? 'unknown';
                                            $type_badge = match($table_type) {
                                                'structure' => '<span class="badge bg-primary">ساختار</span>',
                                                'data' => '<span class="badge bg-success">داده</span>',
                                                'drop' => '<span class="badge bg-danger">حذف</span>',
                                                default => '<span class="badge bg-secondary">نامشخص</span>'
                                            };
                                            $status_badge = $table_exists ? '<span class="badge bg-success">موجود</span>' : '<span class="badge bg-warning text-dark">وجود ندارد</span>';
                                            $sample = '-';
                                            if (!empty($table_data['data'][0])) {
                                                $first_item = $table_data['data'][0];
                                                $first_insert = is_array($first_item) ? ($first_item['sql'] ?? '') : $first_item;
                                                if (!empty($first_insert) && is_string($first_insert)) {
                                                    if (preg_match('/VALUES\s*\((.*)\)/isU', $first_insert, $matches)) {
                                                        $vals = $matches[1];
                                                        $sample = htmlspecialchars(mb_substr(preg_replace('/\s+/', ' ', $vals), 0, 80)) . '...';
                                                    } else {
                                                        $sample = htmlspecialchars(mb_substr(preg_replace('/\s+/', ' ', $first_insert), 0, 80)) . '...';
                                                    }
                                                }
                                            }
                                        ?>
                                            <tr>
                                                <td>
                                                    <?php if ($record_count > 0 && $table_exists): ?>
                                                        <input type="checkbox" name="tables[<?php echo $table_name; ?>]" value="restore" checked class="table-checkbox">
                                                    <?php else: ?>
                                                        <input type="checkbox" disabled title="قابل بازگردانی نیست">
                                                    <?php endif; ?>
                                                </td>
                                                <td><strong><?php echo $table_name; ?></strong></td>
                                                <td><?php echo $type_badge; ?></td>
                                                <td><?php echo $record_count > 0 ? '<span class="badge bg-info">' . number_format($record_count) . ' رکورد</span>' : '<span class="text-muted">-</span>'; ?></td>
                                                <td><?php echo $status_badge; ?></td>
                                                <td><small class="text-muted" title="<?php echo $sample; ?>"><?php echo $sample; ?></small></td>
                                            </tr>
                                        <?php endforeach;
                                        $conn->close();
                                        ?>
                                    </tbody>
                                </table>
                            </div>

                            <div class="row mt-4">
                                <div class="col-md-6">
                                    <label class="form-label">روش بازگردانی</label>
                                    <select name="restore_method" class="form-select">
                                        <option value="append" selected>افزودن به داده‌های موجود (append)</option>
                                        <option value="truncate">خالی کردن جدول‌ها و سپس درج (truncate + insert)</option>
                                    </select>
                                    <div class="form-text">در حالت truncate، جدول‌های انتخاب‌شده قبل از درج داده‌ها خالی می‌شوند.</div>
                                </div>
                                <div class="col-md-6">
                                    <div class="alert alert-warning">
                                        <h6><i class="bi bi-exclamation-triangle"></i> نکات مهم</h6>
                                        <ul class="mb-0 small">
                                            <li>اگر ستون‌ها در دیتابیس جدید تغییر کرده‌اند، از mapping ستون‌ها استفاده کن (در کد PHP).</li>
                                            <li>سیستم تلاش می‌کند از خطاهای Duplicate جلوگیری کند؛ رکوردهای تداخل‌کننده در گزارش ذخیره می‌شوند.</li>
                                            <li>فایل آپلود شده پس از پردازش حذف می‌شود.</li>
                                        </ul>
                                    </div>
                                </div>
                            </div>

                            <div class="text-center mt-4">
                                <button type="submit" name="restore_tables" class="btn btn-success btn-lg px-5" onclick="return confirmRestoration()">
                                    <i class="bi bi-download"></i> شروع بازگردانی داده‌ها
                                </button>
                                <a href="backup_restore.php" class="btn btn-secondary btn-lg px-5 ms-2">
                                    <i class="bi bi-x-circle"></i> انصراف
                                </a>
                            </div>
                        </form>
                    </div>
                </div>
            <?php endif; ?>

            <!-- نمایش گزارش اگر موجود است -->
            <?php if (isset($_SESSION['restore_report'])):
                $report = $_SESSION['restore_report'];
            ?>
                <div class="card mt-4 border-0 shadow-sm">
                    <div class="card-header bg-light py-3">
                        <h6 class="mb-0"><i class="bi bi-file-earmark-text"></i> گزارش بازگردانی</h6>
                    </div>
                    <div class="card-body">
                        <p>تعداد کل رکوردها: <strong><?php echo number_format($report['total_records'] ?? 0); ?></strong></p>
                        <p>تعداد رکوردهای موفق: <strong><?php echo number_format($report['successful_records'] ?? 0); ?></strong></p>
                        <?php if (!empty($report['duplicates'])): ?>
                            <div class="alert alert-warning">
                                <h6>تداخل شناسه‌ها یا مقادیر یکتا (نمونه)</h6>
                                <ul class="mb-0 small">
                                    <?php foreach (array_slice($report['duplicates'], 0, 10) as $err): ?>
                                        <li><?php echo htmlspecialchars($err); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                                <small class="text-muted">برای جزئیات بیشتر، لاگ سرور را بررسی کنید.</small>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($report['errors'])): ?>
                            <div class="alert alert-danger mt-3">
                                <h6>خطاها (نمونه)</h6>
                                <ul class="mb-0 small">
                                    <?php foreach (array_slice($report['errors'], 0, 10) as $err): ?>
                                        <li><?php echo htmlspecialchars($err); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const selectAll = document.getElementById('selectAll');
    const tableCheckboxes = document.querySelectorAll('.table-checkbox');

    if (selectAll) {
        selectAll.addEventListener('change', function() {
            tableCheckboxes.forEach(checkbox => {
                if (!checkbox.disabled) checkbox.checked = this.checked;
            });
        });
    }

    const uploadForm = document.getElementById('uploadForm');
    const fileInput = document.getElementById('backup_file');

    uploadForm.addEventListener('submit', function(e) {
        const file = fileInput.files[0];
        if (!file) {
            e.preventDefault();
            alert('لطفاً یک فایل انتخاب کنید.');
            return;
        }
        const maxSize = 300 * 1024 * 1024; // 300MB
        if (file.size > maxSize) {
            e.preventDefault();
            alert('حجم فایل بیشتر از 300 مگابایت است.');
            return;
        }
        const submitBtn = uploadForm.querySelector('button[type="submit"]');
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<i class="bi bi-hourglass-split"></i> در حال تحلیل فایل...';
    });
});

function confirmRestoration() {
    const selectedTables = Array.from(document.querySelectorAll('.table-checkbox:checked'));
    if (selectedTables.length === 0) {
        alert('لطفاً حداقل یک جدول برای بازگردانی انتخاب کنید.');
        return false;
    }
    return confirm('آیا از شروع بازگردانی اطمینان دارید؟ این عملیات ممکن است داده‌های موجود را تغییر دهد.');
}
</script>
