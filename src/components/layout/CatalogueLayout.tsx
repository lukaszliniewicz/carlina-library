import AppearanceSurface from '../appearance/AppearanceSurface';
import { Outlet } from 'react-router-dom';

const CatalogueLayout = () => (
    <AppearanceSurface className="free-library-catalogue-layout mx-auto max-w-[120rem] px-3 py-4 sm:px-6 sm:py-8 lg:px-8">
        <div className="animate-fade-in">
            <Outlet />
        </div>
    </AppearanceSurface>
);

export default CatalogueLayout;
