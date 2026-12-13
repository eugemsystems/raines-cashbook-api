import { NavigationType } from "@tailux/constants/app";

export interface NavigationTree {
  id: string;
  type: NavigationType;
  path?: string;
  title?: string;
  transKey?: string;
  icon?: string;
  childs?: NavigationTree[];
}
