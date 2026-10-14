# AH_report_ws_raw_group: The report data takes the group it is sent.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        $groupid = util::resolve_report_group($cm, $context, (int) $groupid);~;
    $to = q~        $groupid = (int) $groupid;~;
}
s/\Q$from\E/$to/;
