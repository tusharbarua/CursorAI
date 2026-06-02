{{-- DomPDF ignores @page margins even with print media; body margins repeat on every page. --}}
@page {
    size: A4 portrait;
    margin: 0;
}

* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

html,
body {
    margin: 0;
    padding: 0;
    width: 100%;
}

body {
    margin: 100pt 58pt;
    width: 479.28pt;
}
