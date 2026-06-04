import type { ReactElement } from "react";
import { Route } from "react-router-dom";
import ProtectedRoute from "../routes/ProtectedRoute";
import { resources } from "./registry";

/**
 * Generate the List/Create/View/Edit routes for every resource.
 * Filament-style URLs: /<base>, /<base>/create, /<base>/:id, /<base>/:id/edit.
 * (React Router v6 ranks by specificity, so `/create` beats `/:id`.)
 */
export function resourceRoutes(): ReactElement[] {
  return resources.flatMap((resource) => {
    const { pages, routeBase, permissions, name } = resource;
    const guard = (element: ReactElement) => (
      <ProtectedRoute permissions={permissions}>{element}</ProtectedRoute>
    );

    const List = pages.list;
    const routes: ReactElement[] = [
      <Route key={`${name}-list`} path={routeBase} element={guard(<List />)} />,
    ];

    if (pages.create) {
      const Create = pages.create;
      routes.push(
        <Route key={`${name}-create`} path={`${routeBase}/create`} element={guard(<Create />)} />,
      );
    }
    if (pages.view) {
      const View = pages.view;
      routes.push(<Route key={`${name}-view`} path={`${routeBase}/:id`} element={guard(<View />)} />);
    }
    if (pages.edit) {
      const Edit = pages.edit;
      routes.push(
        <Route key={`${name}-edit`} path={`${routeBase}/:id/edit`} element={guard(<Edit />)} />,
      );
    }

    return routes;
  });
}
