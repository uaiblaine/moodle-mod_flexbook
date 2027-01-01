# CBB_export_keeps_temp_files: An export leaves its archive in the temporary directory.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                    unlink($temppath);~;
    $to = q~                    $temppath = $temppath;~;
}
s/\Q$from\E/$to/;
