import { NextResponse } from "next/server";
import type { NextRequest } from "next/server";

const publicPaths = ["/login", "/forgot-password", "/reset-password", "/verify-email", "/certificate/verify", "/verify/quotation"];

export function middleware(request: NextRequest) {
  const { pathname } = request.nextUrl;
  // This is only a routing hint. API authorization is always enforced by Laravel.
  // The actual bearer token is never persisted in a cookie.
  const authenticated = request.cookies.get("alektra_authenticated")?.value === "1";

  const isPublic = publicPaths.some(
    (p) => pathname === p || pathname.startsWith(`${p}/`)
  );

  if (!isPublic && !authenticated) {
    const login = new URL("/login", request.url);
    login.searchParams.set("redirect", pathname);
    return NextResponse.redirect(login);
  }

  if (authenticated && pathname === "/login") {
    return NextResponse.redirect(new URL("/", request.url));
  }

  return NextResponse.next();
}

export const config = {
  matcher: ["/((?!_next/static|_next/image|favicon.ico|api).*)"],
};
