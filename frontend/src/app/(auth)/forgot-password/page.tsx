"use client";

import { zodResolver } from "@hookform/resolvers/zod";
import { Sun } from "lucide-react";
import Link from "next/link";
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

const schema = z.object({
  email: z.string().email(),
});

type FormData = z.infer<typeof schema>;

export default function ForgotPasswordPage() {
  const {
    register,
    handleSubmit,
    formState: { isSubmitting },
  } = useForm<FormData>({ resolver: zodResolver(schema) });

  const onSubmit = async (data: FormData) => {
    try {
      await api.post("/auth/forgot-password", data);
      toast.success("If the email exists, a reset link has been sent.");
    } catch {
      toast.success("If the email exists, a reset link has been sent.");
    }
  };

  return (
    <Card className="border-slate-800/50 bg-slate-950/80 text-slate-50 shadow-2xl backdrop-blur">
      <CardHeader className="space-y-4 text-center">
        <div className="mx-auto flex h-12 w-12 items-center justify-center rounded-xl bg-emerald-500/20 text-emerald-400">
          <Sun className="h-6 w-6" />
        </div>
        <CardTitle className="text-xl">Forgot password</CardTitle>
        <CardDescription className="text-slate-400">
          Enter your email to receive a reset link
        </CardDescription>
      </CardHeader>
      <form onSubmit={handleSubmit(onSubmit)}>
        <CardContent>
          <div className="space-y-2">
            <Label htmlFor="email">Email</Label>
            <Input
              id="email"
              type="email"
              className="border-slate-700 bg-slate-900/50"
              {...register("email")}
            />
          </div>
        </CardContent>
        <CardFooter className="flex flex-col gap-3">
          <Button
            type="submit"
            className="w-full bg-emerald-600 hover:bg-emerald-500"
            disabled={isSubmitting}
          >
            Send reset link
          </Button>
          <Link href="/login" className="text-center text-sm text-slate-400 hover:text-emerald-400">
            Back to sign in
          </Link>
        </CardFooter>
      </form>
    </Card>
  );
}
