import type { IncomingMessage, ServerResponse } from "node:http"

type ContactPayload = {
  fullName: string
  company: string
  email: string
  phone: string
  requirement: string
  product: string
  quantity: string
  location: string
  date: string
  notes: string
}

type VercelRequestLike = IncomingMessage & {
  body?: unknown
}

const DEFAULT_TO_EMAIL = "operations@ozjenterprise.com"
const DEFAULT_FROM_EMAIL = "OZJ Supply Enquiry <onboarding@resend.dev>"
const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/
const MAX_BODY_BYTES = 64 * 1024

function sendJson(res: ServerResponse, statusCode: number, payload: Record<string, unknown>) {
  res.statusCode = statusCode
  res.setHeader("Content-Type", "application/json; charset=utf-8")
  res.end(JSON.stringify(payload))
}

function escapeHtml(value: string): string {
  return value
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;")
    .replace(/'/g, "&#39;")
}

function cleanSingleLine(value: unknown): string {
  return typeof value === "string" ? value.replace(/[\r\n]+/g, " ").trim() : ""
}

function cleanMultiLine(value: unknown): string {
  return typeof value === "string" ? value.trim() : ""
}

async function readJsonBody(req: VercelRequestLike): Promise<Record<string, unknown>> {
  if (req.body !== undefined && req.body !== null) {
    if (typeof req.body === "string") {
      return JSON.parse(req.body) as Record<string, unknown>
    }
    if (typeof req.body === "object") {
      return req.body as Record<string, unknown>
    }
  }

  const chunks: Buffer[] = []
  let totalBytes = 0

  for await (const chunk of req) {
    const buffer = typeof chunk === "string" ? Buffer.from(chunk) : (chunk as Buffer)
    totalBytes += buffer.length
    if (totalBytes > MAX_BODY_BYTES) {
      throw new Error("Request body too large")
    }
    chunks.push(buffer)
  }

  const raw = Buffer.concat(chunks).toString("utf8").trim()
  if (!raw) {
    return {}
  }
  return JSON.parse(raw) as Record<string, unknown>
}

function parsePayload(raw: Record<string, unknown>): {
  data: ContactPayload
  errors: Partial<Record<keyof ContactPayload, string>>
} {
  const data: ContactPayload = {
    fullName: cleanSingleLine(raw.fullName),
    company: cleanSingleLine(raw.company),
    email: cleanSingleLine(raw.email),
    phone: cleanSingleLine(raw.phone),
    requirement: cleanSingleLine(raw.requirement),
    product: cleanSingleLine(raw.product),
    quantity: cleanSingleLine(raw.quantity),
    location: cleanSingleLine(raw.location),
    date: cleanSingleLine(raw.date),
    notes: cleanMultiLine(raw.notes),
  }

  const errors: Partial<Record<keyof ContactPayload, string>> = {}
  if (!data.fullName) errors.fullName = "Please enter your full name"
  if (!data.company) errors.company = "Please enter your company"
  if (!data.email) errors.email = "Please enter your work email"
  else if (!EMAIL_RE.test(data.email)) errors.email = "Enter a valid email address"
  if (!data.requirement) errors.requirement = "Select a supply requirement"

  return { data, errors }
}

function buildEmailHtml(data: ContactPayload): string {
  const rows: Array<[string, string]> = [
    ["Full Name", data.fullName],
    ["Company", data.company],
    ["Work Email", data.email],
    ["Phone", data.phone || "—"],
    ["Supply Requirement", data.requirement],
    ["Product", data.product || "—"],
    ["Estimated Quantity", data.quantity || "—"],
    ["Delivery Location", data.location || "—"],
    ["Required Delivery Date", data.date || "—"],
  ]

  const rowsHtml = rows
    .map(
      ([label, value]) => `
        <tr>
          <td style="padding:10px 14px;border-bottom:1px solid #e5e7eb;font-family:monospace;font-size:12px;text-transform:uppercase;letter-spacing:0.08em;color:#64748b;width:210px;vertical-align:top;">${escapeHtml(label)}</td>
          <td style="padding:10px 14px;border-bottom:1px solid #e5e7eb;font-size:14px;color:#0f172a;vertical-align:top;">${escapeHtml(value)}</td>
        </tr>`,
    )
    .join("")

  const notesHtml = data.notes
    ? `<div style="margin-top:20px;padding:16px;background:#f8fafc;border:1px solid #e5e7eb;">
        <div style="font-family:monospace;font-size:11px;text-transform:uppercase;letter-spacing:0.08em;color:#64748b;margin-bottom:8px;">Additional Requirements</div>
        <div style="font-size:14px;line-height:1.6;color:#0f172a;white-space:pre-wrap;">${escapeHtml(data.notes)}</div>
      </div>`
    : ""

  return `
    <div style="font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;max-width:640px;margin:0 auto;background:#ffffff;border:1px solid #e5e7eb;">
      <div style="background:#0b1f3a;padding:24px 28px;border-bottom:4px solid #f7941d;">
        <div style="font-family:monospace;font-size:11px;letter-spacing:0.16em;text-transform:uppercase;color:#f7941d;">OZJ Oil &amp; Gas</div>
        <h1 style="margin:8px 0 0;font-size:20px;line-height:1.3;color:#ffffff;">New Supply Enquiry</h1>
      </div>
      <div style="padding:24px 28px;">
        <table style="width:100%;border-collapse:collapse;">${rowsHtml}</table>
        ${notesHtml}
      </div>
    </div>
  `
}

function buildEmailText(data: ContactPayload): string {
  return [
    "NEW SUPPLY ENQUIRY — OZJ OIL & GAS",
    "==================================",
    `Full Name: ${data.fullName}`,
    `Company: ${data.company}`,
    `Work Email: ${data.email}`,
    `Phone: ${data.phone || "—"}`,
    `Supply Requirement: ${data.requirement}`,
    `Product: ${data.product || "—"}`,
    `Estimated Quantity: ${data.quantity || "—"}`,
    `Delivery Location: ${data.location || "—"}`,
    `Required Delivery Date: ${data.date || "—"}`,
    "",
    "Additional Requirements:",
    data.notes || "—",
  ].join("\n")
}

export default async function handler(req: VercelRequestLike, res: ServerResponse) {
  if (req.method !== "POST") {
    res.setHeader("Allow", "POST")
    return sendJson(res, 405, { error: "Method not allowed" })
  }

  let rawBody: Record<string, unknown>
  try {
    rawBody = await readJsonBody(req)
  } catch (err) {
    const message = err instanceof Error ? err.message : "Invalid JSON request body"
    return sendJson(res, 400, { error: message })
  }

  const { data, errors } = parsePayload(rawBody)
  if (Object.keys(errors).length > 0) {
    return sendJson(res, 400, {
      error: "Please check the required fields and try again.",
      errors,
    })
  }

  const toEmail = process.env.CONTACT_TO_EMAIL || DEFAULT_TO_EMAIL

  // Resend API delivery is temporarily commented out while using Hostinger PHP mail() in public/api/contact.php.
  // In local Vite dev, log the validated enquiry and return success.
  console.info("[dev] Contact enquiry queued for", toEmail, {
    fullName: data.fullName,
    company: data.company,
    email: data.email,
    requirement: data.requirement,
  })
  return sendJson(res, 200, { ok: true, to: toEmail })

  /*
  const apiKey = process.env.RESEND_API_KEY
  if (!apiKey) {
    return sendJson(res, 500, {
      error: "Email service is not configured. Please set RESEND_API_KEY.",
    })
  }

  const fromEmail = process.env.RESEND_FROM_EMAIL || DEFAULT_FROM_EMAIL

  try {
    const resendResponse = await fetch("https://api.resend.com/emails", {
      method: "POST",
      headers: {
        Authorization: `Bearer ${apiKey}`,
        "Content-Type": "application/json",
      },
      body: JSON.stringify({
        from: fromEmail,
        to: [toEmail],
        reply_to: data.email,
        subject: `Supply Enquiry: ${data.requirement} — ${data.company}`,
        html: buildEmailHtml(data),
        text: buildEmailText(data),
      }),
    })

    const result = (await resendResponse.json().catch(() => ({}))) as {
      id?: string
      message?: string
      error?: { message?: string }
    }

    if (!resendResponse.ok) {
      const detail = result.message || result.error?.message || "Failed to send email via Resend"
      console.error("Resend API error:", resendResponse.status, detail)
      return sendJson(res, 502, {
        error: "Unable to send your request right now. Please try again or email us directly.",
      })
    }

    return sendJson(res, 200, { ok: true, id: result.id ?? null })
  } catch (err) {
    console.error("Contact submission error:", err)
    return sendJson(res, 500, {
      error: "Unexpected error while sending your request. Please try again later.",
    })
  }
  */
}

