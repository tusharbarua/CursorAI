{{-- Fixed footer: generated timestamp (left) and page X of Y (right). --}}
<script type="text/php">
    if (isset($pdf)) {
        $font = "DejaVu Sans";
        $size = 7;
        $color = array(0.35, 0.35, 0.35);
        $y = 28;
        $leftX = 50;
        $pdf->page_text($leftX, $y, "Generated: {{ $generatedAt }}", $font, $size, $color);
        $pdf->page_text(495, $y, "Page {PAGE_NUM} of {PAGE_COUNT}", $font, $size, $color);
    }
</script>
