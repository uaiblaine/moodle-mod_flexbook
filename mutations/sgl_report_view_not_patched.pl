# SGL_report_view_not_patched: A clamped completion keeps the XP the client claimed in its report view.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if ($detail->xp !== $originalxp && isset($detail->reportView)) {~;
    $to = q~        if (false) {~;
}
s/\Q$from\E/$to/;
