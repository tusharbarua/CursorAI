"use client";

import { zodResolver } from "@hookform/resolvers/zod";
import { Sun } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useForm } from "react-hook-form";
import { toast } from "sonner";
import { z } from "zod";
import { Button } from "@/components/ui/button";
import {
  Card,
  CardContent,
  CardDescription,
  CardFooter,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import api from "@/lib/api";
import { loginEndpointPath } from "@/lib/api-base-url";
import { getLoginErrorMessage, parseLoginSuccess } from "@/lib/auth-login";
import { getDefaultHomeRoute } from "@/lib/default-home-route";
import { useAuthStore } from "@/stores/auth-store";
import type { ApiSuccessResponse, AuthLoginResponse } from "@/types/api";

const loginSchema = z.object({
  email: z.string().email("Enter a valid email address"),
  password: z.string().min(6, "Password must be at least 6 characters"),
});

type LoginForm = z.infer<typeof loginSchema>;

export default function LoginPage() {
  const router = useRouter();
  const setAuth = useAuthStore((s) => s.setAuth);

  const {
    register,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<LoginForm>({
    resolver: zodResolver(loginSchema),
    defaultValues: {
      email: "",
      password: "",
    },
  });

  const onSubmit = async (data: LoginForm) => {
    try {
      const response = await api.post<ApiSuccessResponse<AuthLoginResponse>>(
        loginEndpointPath(),
        data
      );
      const { token, user } = parseLoginSuccess(response);
      setAuth(token, user);
      toast.success("Welcome back!");
      router.push(getDefaultHomeRoute(user));
    } catch (error) {
      toast.error(getLoginErrorMessage(error));
    }
  };

  return (
    <Card className="border-slate-800/50 bg-slate-950/80 text-slate-50 shadow-2xl backdrop-blur">
      <CardHeader className="space-y-4 text-center">
        <div className="mx-auto flex h-12 w-12 items-center justify-center rounded-xl bg-emerald-500/20 text-emerald-400">
          <Sun className="h-6 w-6" />
        </div>
        <div>
          <CardTitle className="text-xl">Alektra Renewable ERP</CardTitle>
          <CardDescription className="text-slate-400">
            Sign in to your solar EPC workspace
          </CardDescription>
        </div>
      </CardHeader>
      <form onSubmit={handleSubmit(onSubmit)}>
        <CardContent className="space-y-4">
          <div className="space-y-2">
            <Label htmlFor="email" className="text-slate-200">
              Email
            </Label>
            <Input
              id="email"
              type="email"
              placeholder="you@alektraepc.com"
              className="border-slate-700 bg-slate-900/50 text-slate-50 placeholder:text-slate-500"
              {...register("email")}
            />
            {errors.email && (
              <p className="text-xs text-red-400">{errors.email.message}</p>
            )}
          </div>
          <div className="space-y-2">
            <Label htmlFor="password" className="text-slate-200">
              Password
            </Label>
            <Input
              id="password"
              type="password"
              placeholder="••••••••"
              className="border-slate-700 bg-slate-900/50 text-slate-50"
              {...register("password")}
            />
            {errors.password && (
              <p className="text-xs text-red-400">{errors.password.message}</p>
            )}
          </div>
        </CardContent>
        <CardFooter className="flex flex-col gap-4">
          <Button
            type="submit"
            className="w-full bg-emerald-600 hover:bg-emerald-500"
            disabled={isSubmitting}
          >
            {isSubmitting ? "Signing in…" : "Sign in"}
          </Button>
          <Link
            href="/forgot-password"
            className="text-center text-sm text-slate-400 hover:text-emerald-400"
          >
            Forgot password?
          </Link>
        </CardFooter>
      </form>
    </Card>
  );
}
