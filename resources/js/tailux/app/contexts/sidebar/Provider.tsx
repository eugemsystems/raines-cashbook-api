import { ReactNode, useLayoutEffect } from "react";

import { useDidUpdate, useDisclosure } from "@tailux/hooks";
import { useBreakpointsContext } from "../breakpoint/context";
import { SidebarContext, type SidebarContextValue } from "./context";

const initialState: SidebarContextValue = {
  isExpanded: true,
  toggle: () => {},
  open: () => {},
  close: () => {},
};

export function SidebarProvider({ children }: { children: ReactNode }) {
  const { xlAndUp, lgAndDown, name } = useBreakpointsContext();

  const [isExpanded, { open, close, toggle }] = useDisclosure(
    initialState.isExpanded && xlAndUp,
  );

  useDidUpdate(() => {
    if (lgAndDown) {
      close();
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [name]);

  useLayoutEffect(() => {
    const documentBody = document?.body;
    if (documentBody) {
      if (isExpanded) {
        documentBody.classList.add("is-sidebar-open");
      } else {
        documentBody.classList.remove("is-sidebar-open");
      }
    }
  }, [isExpanded]);

  if (!children) {
    return null;
  }

  return (
    <SidebarContext
      value={{
        isExpanded,
        toggle,
        open,
        close,
      }}
    >
      {children}
    </SidebarContext>
  );
}
