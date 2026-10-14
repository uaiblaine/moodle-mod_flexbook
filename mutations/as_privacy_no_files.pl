# AS_privacy_no_files: The export leaves the log files out.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                $writer->export_area_files(array_merge($folder, [$area]), 'mod_flexbook', $area, $data->id);~;
    $to = q~                $area = (string) $area;~;
}
s/\Q$from\E/$to/;
