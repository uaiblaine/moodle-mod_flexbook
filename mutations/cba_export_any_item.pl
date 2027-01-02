# CBA_export_any_item: An export carries a content bank item the exporter may not see.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                && \ivplugin_contentbank\main::can_use_content($contentid, (int) $courseid)
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
