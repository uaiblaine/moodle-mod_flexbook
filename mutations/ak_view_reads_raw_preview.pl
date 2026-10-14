# AK_view_reads_raw_preview: view.php takes preview from the address.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~$preview = \\mod_flexbook\\util::resolve_preview($previewrequested, $modulecontext);~;
    $to = q~$preview = $previewrequested;~;
}
s/\Q$from\E/$to/;
