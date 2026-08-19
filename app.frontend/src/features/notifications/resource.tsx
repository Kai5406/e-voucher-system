import OutboxIcon from "@mui/icons-material/esm/Outbox";
import TextsmsIcon from "@mui/icons-material/esm/Textsms";
import DescriptionIcon from "@mui/icons-material/esm/Description";
import type { ResourceConfig } from "../../resources/types";
import OutboxListPage from "./pages/OutboxListPage";
import OutboxViewPage from "./pages/OutboxViewPage";
import SmsLogListPage from "./pages/SmsLogListPage";
import SmsLogViewPage from "./pages/SmsLogViewPage";
import MessageTemplatesListPage from "./pages/MessageTemplatesListPage";
import MessageTemplateEditPage from "./pages/MessageTemplateEditPage";

/**
 * Three surfaces over one domain, split because they answer different
 * questions: the outbox is "what is the platform trying to send", the log is
 * "what did the carrier do with it", and templates are "what does it say".
 *
 * All three gate on `notifications.view`; the actions inside them gate
 * separately (resend / cancel / templates / export), so a support desk can be
 * given the read-only view without the ability to spend SMS credit.
 */

export const outboxResource: ResourceConfig = {
  name: "outbox",
  routeBase: "notifications/outbox",
  label: { singular: "Outbox message", plural: "Outbox" },
  icon: OutboxIcon,
  navGroup: "notifications",
  navSort: 0,
  permissions: ["notifications.view"],
  pages: {
    list: OutboxListPage,
    view: OutboxViewPage,
  },
};

export const smsLogResource: ResourceConfig = {
  name: "sms-log",
  routeBase: "notifications/sms-log",
  label: { singular: "SMS", plural: "SMS delivery log" },
  icon: TextsmsIcon,
  navGroup: "notifications",
  navSort: 1,
  permissions: ["notifications.view"],
  pages: {
    list: SmsLogListPage,
    view: SmsLogViewPage,
  },
};

export const messageTemplatesResource: ResourceConfig = {
  name: "message-templates",
  routeBase: "notifications/templates",
  label: { singular: "Message template", plural: "Message templates" },
  icon: DescriptionIcon,
  navGroup: "notifications",
  navSort: 2,
  permissions: ["notifications.view"],
  pages: {
    list: MessageTemplatesListPage,
    // No separate view page: the editor IS the view, and it renders read-only
    // for anyone without `notifications.templates`.
    edit: MessageTemplateEditPage,
  },
};
