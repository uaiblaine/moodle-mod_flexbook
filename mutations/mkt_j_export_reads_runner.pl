# MKT_J_export_reads_runner: the export reads the user running it instead of the request's subject.
BEGIN {
    $from = q~        $user = $contextlist->get_user();
        $userid = $user->id;~;
    $to = q~        $user = $GLOBALS['USER'];
        $userid = $user->id;~;
}
s/\Q$from\E/$to/;
