# BB_pack_destination_from_pack: the destination of an imported row is whatever the pack names.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                $item->courseid = $courseid;
                $item->cmid = $module;
                $item->annotationid = $instanceid;~;
    $to = q~                $item->courseid = $item->courseid ?? $courseid;
                $item->cmid = $item->cmid ?? $module;
                $item->annotationid = $item->annotationid ?? $instanceid;~;
}
s/\Q$from\E/$to/;
